<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class CatalogImportController extends Controller
{
    public function create(): View
    {
        return view('admin.catalog-import');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Unable to create the image template.');
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['product_name', 'image_1_filename', 'image_2_filename', 'image_3_filename', 'image_4_filename'], ',', '"', '');

            Product::query()->orderBy('name')->each(function (Product $product) use ($stream): void {
                fputcsv($stream, [$product->name, '', '', '', ''], ',', '"', '');
            });

            fclose($stream);
        }, 'product-image-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'catalog' => ['required', 'file', 'extensions:csv,xlsx', 'max:10240'],
            'images' => ['nullable', 'array', 'max:100'],
            'images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'mapping' => ['nullable', 'file', 'extensions:csv', 'max:5120'],
        ]);

        $catalog = $validated['catalog'];
        $extension = strtolower($catalog->getClientOriginalExtension());
        $rows = $extension === 'xlsx' ? $this->readXlsx($catalog) : $this->readCsv($catalog);

        if ($rows === []) {
            return back()->withErrors(['catalog' => 'The catalogue file does not contain any product rows.']);
        }

        $createdProducts = 0;
        $updatedProducts = 0;

        DB::transaction(function () use ($rows, &$createdProducts, &$updatedProducts): void {
            foreach ($rows as $row) {
                $name = trim((string) ($row['product'] ?? $row['name'] ?? ''));
                $categoryName = trim((string) ($row['category'] ?? ''));
                $priceValue = $row['price_kes'] ?? $row['price_kes_'] ?? $row['price'] ?? 0;
                $price = (int) preg_replace('/[^0-9]/', '', (string) $priceValue);
                $stock = (int) preg_replace('/[^0-9]/', '', (string) ($row['stock'] ?? $row['stock_quantity'] ?? 0));
                $specifications = trim((string) ($row['specifications'] ?? ''));
                $description = trim((string) ($row['description'] ?? ''));

                if ($name === '' || $categoryName === '') {
                    continue;
                }

                $category = Category::query()->firstOrCreate(
                    ['slug' => Str::slug($categoryName)],
                    ['name' => $categoryName, 'is_active' => true, 'sort_order' => 0],
                );

                $attributes = [
                    'category_id' => $category->id,
                    'name' => $name,
                    'price' => $price,
                    'stock_quantity' => $stock,
                    'specifications' => $specifications !== '' ? $specifications : null,
                    'description' => $description !== '' ? $description : null,
                    'is_active' => true,
                ];

                $product = Product::withTrashed()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

                if ($product?->trashed()) {
                    throw ValidationException::withMessages([
                        'catalog' => "'{$product->name}' is in the archive. Restore it before importing it again.",
                    ]);
                }

                if ($product === null) {
                    Product::query()->create([
                        'compare_at_price' => null,
                        'badge' => null,
                        'is_featured' => false,
                        'is_new' => false,
                        ...$attributes,
                    ]);
                    $createdProducts++;
                } else {
                    $product->update($attributes);
                    $updatedProducts++;
                }
            }
        });

        $imageUpdated = 0;

        if (isset($validated['mapping'], $validated['images'])) {
            $imageUpdated = $this->storeMappedImages($validated['mapping'], $validated['images']);
        }

        $message = "Catalogue import complete: {$createdProducts} created, {$updatedProducts} updated.";

        if ($imageUpdated > 0) {
            $message .= " {$imageUpdated} products received images.";
        }

        return redirect()->route('admin.catalog-import')->with('success', $message);
    }

    private function readCsv(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw new RuntimeException('Unable to access the uploaded catalogue file.');
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the uploaded catalogue file.');
        }

        try {
            $headers = fgetcsv($stream, separator: ',', enclosure: '"', escape: '');

            if ($headers === false) {
                return [];
            }

            $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
            $headers = array_map(fn (string $header): string => $this->normalizeHeader($header), $headers);
            $rows = [];

            while (($values = fgetcsv($stream, separator: ',', enclosure: '"', escape: '')) !== false) {
                if (array_filter($values, fn (string $value): bool => trim($value) !== '') === []) {
                    continue;
                }

                $rows[] = array_combine($headers, array_pad(array_map(fn (string $value): string => trim($value), $values), count($headers), ''));
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function readXlsx(UploadedFile $file): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw new RuntimeException('Unable to access the uploaded XLSX file.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the uploaded XLSX file.');
        }

        $sharedStrings = [];

        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $document = simplexml_load_string($xml);

            if ($document !== false) {
                foreach ($document->si as $item) {
                    $textNodes = $item->xpath('.//t') ?: [];
                    $sharedStrings[] = implode('', array_map(fn ($node): string => (string) $node, $textNodes));
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('The XLSX file does not contain a first worksheet.');
        }

        $sheet = simplexml_load_string($sheetXml);

        if ($sheet === false) {
            throw new RuntimeException('Unable to read the XLSX worksheet.');
        }

        $matrix = [];

        foreach ($sheet->sheetData->row as $row) {
            $values = [];

            foreach ($row->c as $cell) {
                $reference = (string) $cell['r'];
                preg_match('/([A-Z]+)/', $reference, $columnMatch);
                $column = $this->columnIndex($columnMatch[1] ?? 'A');
                $type = (string) $cell['t'];
                $value = (string) $cell->v;

                if ($type === 's' && is_numeric($value)) {
                    $value = $sharedStrings[(int) $value] ?? '';
                } elseif ($type === 'inlineStr') {
                    $textNodes = $cell->is->xpath('.//t') ?: [];
                    $value = implode('', array_map(fn ($node): string => (string) $node, $textNodes));
                }

                $values[$column] = trim($value);
            }

            ksort($values);
            $matrix[] = array_values($values);
        }

        if ($matrix === []) {
            return [];
        }

        $headers = array_map(fn (string $header): string => $this->normalizeHeader($header), $matrix[0]);
        $rows = [];

        foreach (array_slice($matrix, 1) as $values) {
            if (array_filter($values, fn (string $value): bool => trim($value) !== '') === []) {
                continue;
            }

            $values = array_pad($values, count($headers), '');
            $rows[] = array_combine($headers, $values);
        }

        return $rows;
    }

    private function storeMappedImages(UploadedFile $mapping, array $images): int
    {
        $mappingRows = $this->readCsv($mapping);
        $byFilename = [];

        foreach ($images as $image) {
            $byFilename[mb_strtolower($image->getClientOriginalName())] = $image;
        }

        $updated = 0;

        DB::transaction(function () use ($mappingRows, $byFilename, &$updated): void {
            foreach ($mappingRows as $row) {
                $productName = trim((string) ($row['product_name'] ?? $row['name'] ?? ''));

                if ($productName === '') {
                    continue;
                }

                $product = Product::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($productName)])->first();

                if ($product === null) {
                    continue;
                }

                $gallery = [];
                $mainPath = null;

                for ($index = 1; $index <= 4; $index++) {
                    $filename = trim((string) ($row["image_{$index}_filename"] ?? ''));
                    $image = $byFilename[mb_strtolower($filename)] ?? null;

                    if ($image === null) {
                        continue;
                    }

                    $path = $image->store('products', 'public');

                    if ($path === false) {
                        throw new RuntimeException('A product image could not be saved.');
                    }

                    if ($index === 1) {
                        $mainPath = $path;
                    } else {
                        $gallery[] = $path;
                    }
                }

                if ($mainPath !== null) {
                    $product->image_path = $mainPath;
                    $product->image_url = null;
                }

                if ($gallery !== []) {
                    $product->gallery_image_paths = $gallery;
                }

                if ($mainPath !== null || $gallery !== []) {
                    $product->save();
                    $updated++;
                }
            }
        });

        return $updated;
    }

    private function normalizeHeader(string $header): string
    {
        $header = strtolower(trim($header));

        return trim(preg_replace('/[^a-z0-9]+/', '_', $header) ?: '', '_');
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index - 1;
    }
}

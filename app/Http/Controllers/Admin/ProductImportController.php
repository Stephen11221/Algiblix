<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    private const REQUIRED_HEADERS = ['name', 'category', 'price', 'stock_quantity'];

    private const OPTIONAL_HEADERS = [
        'description',
        'specifications',
        'compare_at_price',
        'badge',
        'is_active',
        'is_featured',
        'is_new',
    ];

    public function create(): View
    {
        return view('admin.products.import');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Unable to create the product import template.');
            }

            $headers = [...self::REQUIRED_HEADERS, ...self::OPTIONAL_HEADERS];

            if (fputcsv($stream, $headers, ',', '"', '') === false) {
                fclose($stream);

                throw new RuntimeException('Unable to write the product import template.');
            }

            fclose($stream);
        }, 'product-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function missingSpecifications(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Unable to create the missing specifications CSV.');
            }

            $headers = ['name', 'category', 'price', 'stock_quantity', 'specifications'];

            fwrite($stream, "\xEF\xBB\xBF");

            if (fputcsv($stream, $headers, ',', '"', '') === false) {
                fclose($stream);

                throw new RuntimeException('Unable to write the missing specifications CSV.');
            }

            $products = Product::query()
                ->with('category:id,name')
                ->orderBy('id')
                ->get();

            foreach ($products as $product) {
                if (! $product->contentChecks()['specifications']['passed']) {
                    fputcsv($stream, [
                        $product->name,
                        $product->category?->name ?? '',
                        $product->price,
                        $product->stock_quantity,
                        $product->specifications ?? '',
                    ], ',', '"', '');
                }
            }

            fclose($stream);
        }, 'products-missing-specifications.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): RedirectResponse
    {
        $validatedFile = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:5120'],
        ])['file'];

        $path = $validatedFile->getRealPath();

        if ($path === false) {
            throw new RuntimeException('Unable to access the uploaded CSV file.');
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the uploaded CSV file.');
        }

        try {
            $headers = fgetcsv($stream, separator: ',', enclosure: '"', escape: '');

            if ($headers === false) {
                return back()->withErrors(['file' => 'The CSV file is empty.']);
            }

            $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
            $headers = array_map(fn (string $header): string => $this->normalizeHeader($header), $headers);
            $allowedHeaders = [...self::REQUIRED_HEADERS, ...self::OPTIONAL_HEADERS];
            $headerErrors = [];

            if (array_diff(self::REQUIRED_HEADERS, $headers) !== []) {
                $missingHeaders = implode(', ', array_diff(self::REQUIRED_HEADERS, $headers));
                $headerErrors[] = "Missing required column(s): {$missingHeaders}.";
            }

            if (array_diff($headers, $allowedHeaders) !== []) {
                $unknownHeaders = implode(', ', array_diff($headers, $allowedHeaders));
                $headerErrors[] = "Unknown column(s): {$unknownHeaders}.";
            }

            if (count($headers) !== count(array_unique($headers))) {
                $headerErrors[] = 'Column names must be unique.';
            }

            if ($headerErrors !== []) {
                return back()->withErrors(['file' => $headerErrors]);
            }

            $rows = [];
            $rowNumber = 1;

            while (($values = fgetcsv($stream, separator: ',', enclosure: '"', escape: '')) !== false) {
                $rowNumber++;

                if (array_filter($values, fn (string $value): bool => trim($value) !== '') === []) {
                    continue;
                }

                if (count($values) > count($headers)) {
                    $rows[] = ['line' => $rowNumber, 'error' => "Row {$rowNumber} has more values than the header row."];

                    continue;
                }

                $values = array_pad($values, count($headers), '');
                $rows[] = [
                    'line' => $rowNumber,
                    'values' => array_combine($headers, array_map(fn (string $value): string => trim($value), $values)),
                ];
            }
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            return back()->withErrors(['file' => 'The CSV file does not contain any product rows.']);
        }

        $categories = Category::query()
            ->get(['id', 'name'])
            ->keyBy(fn (Category $category): string => mb_strtolower($category->name));
        $seenNames = [];
        $rowErrors = [];
        $productsToImport = [];

        foreach ($rows as $row) {
            if (isset($row['error'])) {
                $rowErrors[] = $row['error'];

                continue;
            }

            $values = $row['values'];
            $name = $values['name'];
            $nameKey = mb_strtolower($name);

            if (isset($seenNames[$nameKey])) {
                $rowErrors[] = "Row {$row['line']}: the product name '{$name}' appears more than once in the file.";

                continue;
            }

            $seenNames[$nameKey] = true;
            $category = $categories->get(mb_strtolower($values['category']));

            if ($category === null) {
                $rowErrors[] = "Row {$row['line']}: category '{$values['category']}' does not match an existing category.";

                continue;
            }

            $input = [
                'name' => $name,
                'price' => $values['price'],
                'stock_quantity' => $values['stock_quantity'],
            ];

            foreach (self::OPTIONAL_HEADERS as $header) {
                if (! in_array($header, $headers, true) || $values[$header] === '') {
                    continue;
                }

                $input[$header] = in_array($header, ['is_active', 'is_featured', 'is_new'], true)
                    ? $this->parseBoolean($values[$header])
                    : $values[$header];
            }

            $validator = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'],
                'price' => ['required', 'integer', 'min:0', 'max:4294967295'],
                'compare_at_price' => ['nullable', 'integer', 'gte:price', 'max:4294967295'],
                'description' => ['nullable', 'string', 'max:2000'],
                'specifications' => ['nullable', 'string', 'max:10000'],
                'badge' => ['nullable', 'string', 'max:50'],
                'stock_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
                'is_active' => ['nullable', 'boolean'],
                'is_featured' => ['nullable', 'boolean'],
                'is_new' => ['nullable', 'boolean'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $rowErrors[] = "Row {$row['line']}: {$message}";
                }

                continue;
            }

            $productsToImport[] = [
                'name_key' => $nameKey,
                'attributes' => [...$validator->validated(), 'category_id' => $category->id],
            ];
        }

        if ($rowErrors !== []) {
            return back()->withErrors(['file' => $rowErrors]);
        }

        $nameKeys = array_column($productsToImport, 'name_key');
        $existingProducts = Product::query()
            ->whereIn(DB::raw('LOWER(name)'), $nameKeys)
            ->get()
            ->keyBy(fn (Product $product): string => mb_strtolower($product->name));
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($productsToImport, $existingProducts, &$created, &$updated): void {
            foreach ($productsToImport as $productData) {
                $product = $existingProducts->get($productData['name_key']);

                if ($product !== null) {
                    $product->update($productData['attributes']);
                    $updated++;

                    continue;
                }

                Product::query()->create([
                    'description' => null,
                    'compare_at_price' => null,
                    'badge' => null,
                    'is_active' => true,
                    'is_featured' => false,
                    'is_new' => false,
                    ...$productData['attributes'],
                ]);
                $created++;
            }
        });

        return redirect()
            ->route('admin.products.index')
            ->with('success', "Product import complete: {$created} created, {$updated} updated.");
    }

    private function normalizeHeader(string $header): string
    {
        return preg_replace('/[\s-]+/', '_', strtolower(trim($header))) ?? '';
    }

    private function parseBoolean(string $value): bool|string
    {
        return match (strtolower($value)) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $value,
        };
    }
}

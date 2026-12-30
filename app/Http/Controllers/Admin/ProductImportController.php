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
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    private const REQUIRED_HEADERS = ['name'];

    private const OPTIONAL_HEADERS = [
        'category',
        'price',
        'stock_quantity',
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

            if (array_intersect($headers, self::OPTIONAL_HEADERS) === []) {
                $headerErrors[] = 'Include at least one product field besides name.';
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
            ->get(['id', 'name', 'slug'])
            ->keyBy(fn (Category $category): string => mb_strtolower($category->name));
        $categorySlugs = $categories->pluck('id', 'slug');
        $newCategories = [];
        $newCategorySlugs = [];
        $nameKeys = array_values(array_unique(array_map(
            fn (array $row): string => mb_strtolower($row['values']['name']),
            array_filter($rows, fn (array $row): bool => isset($row['values'])),
        )));
        $existingProducts = Product::withTrashed()
            ->whereIn(DB::raw('LOWER(name)'), $nameKeys)
            ->get()
            ->keyBy(fn (Product $product): string => mb_strtolower($product->name));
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
            $existingProduct = $existingProducts->get($nameKey);

            if ($existingProduct?->trashed()) {
                $rowErrors[] = "Row {$row['line']}: '{$name}' is in the archive. Restore it before importing it again.";

                continue;
            }

            $missingCreationFields = array_filter(
                ['category', 'price', 'stock_quantity'],
                fn (string $field): bool => ! in_array($field, $headers, true) || $values[$field] === '',
            );

            if ($existingProduct === null && $missingCreationFields !== []) {
                $rowErrors[] = "Row {$row['line']}: new products require category, price, and stock_quantity.";

                continue;
            }

            $input = ['name' => $name];
            $categoryKey = null;

            foreach (self::OPTIONAL_HEADERS as $header) {
                if (! in_array($header, $headers, true) || $values[$header] === '') {
                    continue;
                }

                if ($header === 'category') {
                    $categoryName = $values[$header];
                    $categoryKey = mb_strtolower($categoryName);

                    if (! $categories->has($categoryKey) && ! isset($newCategories[$categoryKey])) {
                        $categoryValidator = Validator::make(['name' => $categoryName], [
                            'name' => ['required', 'string', 'max:255'],
                        ]);
                        $slug = Str::slug($categoryName);

                        if ($categoryValidator->fails() || $slug === '' || mb_strlen($slug) > 255) {
                            $rowErrors[] = "Row {$row['line']}: category '{$categoryName}' must have a valid name and URL slug.";

                            continue 2;
                        }

                        if ($categorySlugs->has($slug) || isset($newCategorySlugs[$slug])) {
                            $rowErrors[] = "Row {$row['line']}: category '{$categoryName}' generates a URL slug already in use.";

                            continue 2;
                        }

                        $newCategories[$categoryKey] = ['name' => $categoryName, 'slug' => $slug];
                        $newCategorySlugs[$slug] = true;
                    }

                    continue;
                }

                $input[$header] = match (true) {
                    in_array($header, ['is_active', 'is_featured', 'is_new'], true) => $this->parseBoolean($values[$header]),
                    default => $values[$header],
                };
            }

            $comparisonPrice = $input['price'] ?? $existingProduct?->price;
            $compareAtPriceRule = $comparisonPrice === null
                ? 'gte:price'
                : 'gte:'.$comparisonPrice;

            $validator = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'],
                'price' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
                'compare_at_price' => ['sometimes', 'integer', $compareAtPriceRule, 'max:4294967295'],
                'description' => ['sometimes', 'string', 'max:2000'],
                'specifications' => ['sometimes', 'string', 'max:10000'],
                'badge' => ['sometimes', 'string', 'max:50'],
                'stock_quantity' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
                'is_active' => ['sometimes', 'boolean'],
                'is_featured' => ['sometimes', 'boolean'],
                'is_new' => ['sometimes', 'boolean'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $rowErrors[] = "Row {$row['line']}: {$message}";
                }

                continue;
            }

            $productsToImport[] = [
                'name_key' => $nameKey,
                'category_key' => $categoryKey,
                'attributes' => $validator->validated(),
            ];
        }

        if ($rowErrors !== []) {
            return back()->withErrors(['file' => $rowErrors]);
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($productsToImport, $existingProducts, $categories, $newCategories, &$created, &$updated): void {
            foreach ($newCategories as $key => $categoryData) {
                $categories->put($key, Category::query()->create([
                    ...$categoryData,
                    'is_active' => true,
                    'sort_order' => 0,
                ]));
            }

            foreach ($productsToImport as $productData) {
                $product = $existingProducts->get($productData['name_key']);
                $attributes = $productData['attributes'];

                if ($productData['category_key'] !== null) {
                    $attributes['category_id'] = $categories->get($productData['category_key'])->id;
                }

                if ($product !== null) {
                    $product->update($attributes);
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
                    ...$attributes,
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

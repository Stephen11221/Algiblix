<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CategoryImportController extends Controller
{
    private const HEADERS = ['name', 'description', 'image_url', 'sort_order', 'is_active'];

    public function create(): View
    {
        return view('admin.categories.import');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Unable to create the category import template.');
            }

            if (fputcsv($stream, self::HEADERS, ',', '"', '') === false) {
                fclose($stream);

                throw new RuntimeException('Unable to write the category import template.');
            }

            fclose($stream);
        }, 'category-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): RedirectResponse
    {
        $file = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:5120'],
        ])['file'];

        $path = $file->getRealPath();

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
            $headerErrors = [];

            if (! in_array('name', $headers, true)) {
                $headerErrors[] = 'The required name column is missing.';
            }

            if (array_diff($headers, self::HEADERS) !== []) {
                $unknownHeaders = implode(', ', array_diff($headers, self::HEADERS));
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
            return back()->withErrors(['file' => 'The CSV file does not contain any category rows.']);
        }

        $categories = Category::query()->get(['id', 'name', 'slug'])->keyBy(
            fn (Category $category): string => mb_strtolower($category->name),
        );
        $slugs = Category::query()->pluck('id', 'slug');
        $seenNames = [];
        $seenSlugs = [];
        $rowErrors = [];
        $categoriesToImport = [];

        foreach ($rows as $row) {
            if (isset($row['error'])) {
                $rowErrors[] = $row['error'];

                continue;
            }

            $values = $row['values'];
            $name = $values['name'];
            $nameKey = mb_strtolower($name);

            if (isset($seenNames[$nameKey])) {
                $rowErrors[] = "Row {$row['line']}: category name '{$name}' appears more than once in the file.";

                continue;
            }

            $seenNames[$nameKey] = true;
            $slug = Str::slug($name);
            $existingCategory = $categories->get($nameKey);

            if ($slug === '') {
                $rowErrors[] = "Row {$row['line']}: category name '{$name}' cannot be converted to a URL slug.";

                continue;
            }

            if (isset($seenSlugs[$slug])) {
                $rowErrors[] = "Row {$row['line']}: category name '{$name}' generates a duplicate URL slug.";

                continue;
            }

            $seenSlugs[$slug] = true;
            $slugOwnerId = $slugs->get($slug);

            if ($slugOwnerId !== null && $slugOwnerId !== $existingCategory?->id) {
                $rowErrors[] = "Row {$row['line']}: category name '{$name}' generates a URL slug already in use.";

                continue;
            }

            $input = ['name' => $name];

            foreach (['description', 'image_url', 'sort_order', 'is_active'] as $header) {
                if (! in_array($header, $headers, true) || $values[$header] === '') {
                    continue;
                }

                $input[$header] = $header === 'is_active'
                    ? $this->parseBoolean($values[$header])
                    : $values[$header];
            }

            $validator = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:160'],
                'image_url' => ['nullable', 'url', 'max:2048'],
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
                'is_active' => ['nullable', 'boolean'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $rowErrors[] = "Row {$row['line']}: {$message}";
                }

                continue;
            }

            $categoriesToImport[] = [
                'name_key' => $nameKey,
                'attributes' => [...$validator->validated(), 'slug' => $slug],
            ];
        }

        if ($rowErrors !== []) {
            return back()->withErrors(['file' => $rowErrors]);
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($categoriesToImport, $categories, &$created, &$updated): void {
            foreach ($categoriesToImport as $categoryData) {
                $category = $categories->get($categoryData['name_key']);

                if ($category !== null) {
                    $category->update($categoryData['attributes']);
                    $updated++;

                    continue;
                }

                Category::query()->create([
                    'description' => null,
                    'image_url' => null,
                    'sort_order' => 0,
                    'is_active' => true,
                    ...$categoryData['attributes'],
                ]);
                $created++;
            }
        });

        return redirect()
            ->route('admin.categories.index')
            ->with('success', "Category import complete: {$created} created, {$updated} updated.");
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

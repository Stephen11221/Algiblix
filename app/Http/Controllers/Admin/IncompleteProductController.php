<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\Rule;

class IncompleteProductController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand' => ['nullable', 'string', 'max:255'],
            'image_status' => ['nullable', Rule::in(['missing', 'incomplete', 'complete'])],
        ]);
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $brand = $validated['brand'] ?? '';
        $imageStatus = $validated['image_status'] ?? '';
        $perPage = 12;
        $page = Paginator::resolveCurrentPage();
        $offset = ($page - 1) * $perPage;
        $incompleteCount = 0;
        $categoryCounts = [];
        $countCategoriesSeparately = $search !== '' || $categoryId !== null || $brand !== '' || $imageStatus !== '';
        $rows = [];

        if ($countCategoriesSeparately) {
            foreach (Product::query()
                ->forIncompleteReview()
                ->select(['id', 'category_id', 'specifications', 'description', 'image_path', 'image_url', 'gallery_image_paths'])
                ->lazyByIdDesc(200) as $product) {
                if (\in_array(false, array_column($product->contentChecks(), 'passed'), true)) {
                    $categoryCounts[$product->category_id] = ($categoryCounts[$product->category_id] ?? 0) + 1;
                }
            }
        }

        foreach (Product::query()
            ->forIncompleteReview()
            ->with('category:id,name')
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->when($brand !== '', fn ($query) => $query->where('brand', $brand))
            ->lazyByIdDesc(200) as $product) {
            $checks = $product->contentChecks();

            if (! in_array(false, array_column($checks, 'passed'), true)) {
                continue;
            }

            if (($imageStatus === 'missing' && $checks['images']['count'] !== 0)
                || ($imageStatus === 'incomplete' && $checks['images']['passed'])
                || ($imageStatus === 'complete' && ! $checks['images']['passed'])) {
                continue;
            }

            $incompleteCount++;
            if (! $countCategoriesSeparately) {
                $categoryCounts[$product->category_id] = ($categoryCounts[$product->category_id] ?? 0) + 1;
            }

            if ($incompleteCount > $offset && count($rows) < $perPage + 1) {
                $rows[] = ['product' => $product, 'checks' => $checks];
            }
        }

        $categoryIds = array_keys($categoryCounts);
        if ($categoryId !== null) {
            $categoryIds[] = $categoryId;
        }
        $categories = Category::query()->whereKey($categoryIds)->orderBy('name')->get();
        $brands = Product::query()->whereNotNull('brand')->where('brand', '!=', '')->distinct()->orderBy('brand')->pluck('brand');

        $products = new Paginator($rows, $perPage, $page, [
            'path' => route('admin.products.incomplete'),
            'query' => array_filter(['search' => $search, 'category_id' => $categoryId, 'brand' => $brand, 'image_status' => $imageStatus], fn ($value) => $value !== '' && $value !== null),
        ]);

        return view('admin.products.incomplete', compact('products', 'search', 'incompleteCount', 'categories', 'categoryId', 'categoryCounts', 'brands', 'brand', 'imageStatus'));
    }
}

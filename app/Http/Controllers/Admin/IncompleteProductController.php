<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

class IncompleteProductController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $validated = $request->validate(['category_id' => ['nullable', 'integer', 'exists:categories,id']]);
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $categories = Category::query()->orderBy('name')->get();
        $perPage = 12;
        $page = Paginator::resolveCurrentPage();
        $offset = ($page - 1) * $perPage;
        $incompleteCount = 0;
        $rows = [];

        foreach (Product::query()
            ->with('category:id,name')
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->lazyByIdDesc(200) as $product) {
            $checks = $product->contentChecks();

            if (! in_array(false, array_column($checks, 'passed'), true)) {
                continue;
            }

            $incompleteCount++;

            if ($incompleteCount > $offset && count($rows) < $perPage + 1) {
                $rows[] = ['product' => $product, 'checks' => $checks];
            }
        }

        $products = new Paginator($rows, $perPage, $page, [
            'path' => route('admin.products.incomplete'),
            'query' => array_filter(['search' => $search, 'category_id' => $categoryId], fn ($value) => $value !== '' && $value !== null),
        ]);

        return view('admin.products.incomplete', compact('products', 'search', 'incompleteCount', 'categories', 'categoryId'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
        $perPage = 12;
        $page = Paginator::resolveCurrentPage();
        $offset = ($page - 1) * $perPage;
        $incompleteCount = 0;
        $rows = [];

        foreach (Product::query()
            ->with('category:id,name')
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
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
            'query' => $search === '' ? [] : ['search' => $search],
        ]);

        return view('admin.products.incomplete', compact('products', 'search', 'incompleteCount'));
    }
}

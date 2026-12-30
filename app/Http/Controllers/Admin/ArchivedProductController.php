<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ArchivedProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $products = Product::onlyTrashed()
            ->with('category')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->latest('deleted_at')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.products.archive', compact('products', 'search'));
    }

    public function restore(Product $product): RedirectResponse
    {
        $product->restore();

        return back()->with('success', "{$product->name} was restored.");
    }

    public function restoreAll(): RedirectResponse
    {
        Product::onlyTrashed()->restore();

        return back()->with('success', 'All archived products were restored.');
    }
}

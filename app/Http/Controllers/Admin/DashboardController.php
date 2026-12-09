<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'productCount' => Product::query()->count(),
            'activeProductCount' => Product::query()->where('is_active', true)->count(),
            'categoryCount' => Category::query()->count(),
            'lowStockCount' => Product::query()->where('stock_quantity', '<=', 3)->count(),
            'recentProducts' => Product::query()->with('category')->latest()->limit(6)->get(),
        ]);
    }
}

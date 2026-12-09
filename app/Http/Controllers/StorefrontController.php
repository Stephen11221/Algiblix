<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    public function __invoke(Request $request): View
    {
        $isCatalog = $request->routeIs('catalog');
        $category = $request->query('category');
        $category = is_string($category) ? $category : '';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';

        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->with('category')
            ->latest()
            ->orderByDesc('id');

        $catalogProducts = null;

        if ($isCatalog) {
            $catalogProducts = (clone $products)
                ->when($category !== '', fn ($query) => $query->whereRelation('category', 'slug', $category))
                ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('description', "%{$search}%")
                    ->orWhereHas('category', fn ($categoryQuery) => $categoryQuery->whereLike('name', "%{$search}%"))))
                ->paginate(12)
                ->appends(array_filter(['category' => $category, 'q' => $search], fn ($value) => $value !== ''))
                ->through($this->productForStorefront(...));
        }

        return view('storefront', [
            'isCatalog' => $isCatalog,
            'selectedCategory' => $category,
            'activeCategory' => $categories->firstWhere('slug', $category),
            'search' => $search,
            'catalogProducts' => $catalogProducts,
            'slides' => $isCatalog ? collect() : HomepageSlide::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (HomepageSlide $slide) => [
                    'eyebrow' => $slide->eyebrow,
                    'title' => $slide->title,
                    'description' => $slide->description,
                    'buttonText' => $slide->button_text,
                    'buttonUrl' => $slide->button_url,
                    'image' => $slide->image,
                ]),
            'categories' => $categories,
            'featuredProducts' => $isCatalog ? collect() : (clone $products)->where('is_featured', true)->limit(4)
                ->get()->map($this->productForStorefront(...)),
            'newArrivals' => $isCatalog ? collect() : (clone $products)->where('is_new', true)->limit(4)
                ->get()->map($this->productForStorefront(...)),
        ]);
    }

    /** @return array{name: string, description: string, price: int, oldPrice: ?int, label: ?string, image: ?string, category: string} */
    private function productForStorefront(Product $product): array
    {
        return [
            'name' => $product->name,
            'description' => $product->description ?? '',
            'price' => $product->price,
            'oldPrice' => $product->compare_at_price,
            'label' => $product->badge,
            'image' => $product->image,
            'category' => $product->category->name,
        ];
    }
}

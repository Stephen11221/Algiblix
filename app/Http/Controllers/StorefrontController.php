<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StorefrontController extends Controller
{
    public function __invoke(Request $request, ?string $product = null): View
    {
        $isHome = $request->routeIs('home');
        $isCatalog = $request->routeIs('catalog');
        $category = $request->query('category');
        $category = is_string($category) ? $category : '';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';

        $products = Product::query()->visibleOnStorefront()->with('category');
        $selectedProduct = $product === null ? null : (clone $products)->findOrFail($product);
        $products->latest()->orderByDesc('id');

        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $cart = $request->session()->get('cart', []);
        $cartItems = $cart === [] ? collect() : Product::query()
            ->visibleOnStorefront()
            ->whereKey(array_keys($cart))
            ->get(['id', 'name', 'price'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'quantity' => $cart[$product->id],
                'subtotal' => $product->price * $cart[$product->id],
            ]);

        $catalogProducts = null;
        $branding = DB::table('settings')->whereIn('key', ['store_name', 'store_logo_path', 'store_logo_size', 'store_favicon_path'])->pluck('value', 'key');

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
            'storeName' => $branding['store_name'] ?? 'Agilix',
            'storeLogo' => ! empty($branding['store_logo_path']) ? Storage::disk('public')->url($branding['store_logo_path']) : null,
            'storeLogoSize' => (int) ($branding['store_logo_size'] ?? 100),
            'storeFavicon' => ! empty($branding['store_favicon_path']) ? Storage::disk('public')->url($branding['store_favicon_path']) : asset('favicon.ico'),
            'selectedCategory' => $category,
            'activeCategory' => $categories->firstWhere('slug', $category),
            'search' => $search,
            'catalogProducts' => $catalogProducts,
            'selectedProduct' => $selectedProduct === null ? null : $this->productForStorefront($selectedProduct) + [
                'categorySlug' => $selectedProduct->category->slug,
                'gallery' => array_map(
                    fn (string $path) => Storage::disk('public')->url($path),
                    array_filter($selectedProduct->gallery_image_paths ?? [], fn ($path) => filled($path)),
                ),
            ],
            'cartItems' => $cartItems,
            'cartMaxQuantity' => CartController::MAX_QUANTITY,
            'slides' => ! $isHome ? collect() : HomepageSlide::query()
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
            'featuredProducts' => ! $isHome ? collect() : (clone $products)->where('is_featured', true)->limit(4)
                ->get()->map($this->productForStorefront(...)),
            'newArrivals' => ! $isHome ? collect() : (clone $products)->where('is_new', true)->limit(4)
                ->get()->map($this->productForStorefront(...)),
        ]);
    }

    /** @return array{id: int, name: string, description: string, specifications: string, price: int, oldPrice: ?int, label: ?string, image: ?string, category: string} */
    private function productForStorefront(Product $product): array
    {
        $image = $product->image;

        if (blank($image)) {
            $galleryPath = Arr::first($product->gallery_image_paths ?? [], fn ($path) => filled($path));
            $image = $galleryPath ? Storage::disk('public')->url($galleryPath) : null;
        }

        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description ?? '',
            'specifications' => $product->specifications ?? '',
            'price' => $product->price,
            'oldPrice' => $product->compare_at_price,
            'label' => $product->badge,
            'image' => $image,
            'category' => $product->category->name,
        ];
    }
}

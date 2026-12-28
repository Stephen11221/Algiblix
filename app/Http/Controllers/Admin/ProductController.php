<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProductController extends Controller
{
    private const DEFAULT_IMAGE_PROMPT = 'Find 4 product images for: {product_name}';

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $products = Product::query()
            ->with('category')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'search' => $search,
            'hasProducts' => Product::query()->exists(),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.create', [
            'product' => (new Product)->fill(['is_active' => true, 'stock_quantity' => 0]),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = $this->saveProduct($this->validatedData($request));

        return redirect()->route('admin.products.index')->with('success', "{$product->name} was added.");
    }

    public function edit(Request $request, Product $product): View
    {
        return view('admin.products.edit', [
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(),
            'imagePrompt' => DB::table('settings')->where('key', 'product_image_prompt')->value('value') ?? self::DEFAULT_IMAGE_PROMPT,
            'returnFilters' => $this->incompleteReturnFilters($request),
        ]);
    }

    public function updateImagePrompt(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('imagePrompt', [
            'image_prompt' => ['required', 'string', 'max:4000', 'regex:/\{product_name\}/'],
        ], [
            'image_prompt.regex' => 'The prompt must contain {product_name}.',
        ]);

        DB::table('settings')->upsert(
            [['key' => 'product_image_prompt', 'value' => $data['image_prompt']]],
            ['key'],
            ['value'],
        );

        return back()->with('success', 'The image prompt was saved for all products.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $returnFilters = $this->incompleteReturnFilters($request);
        $product = $this->saveProduct($this->validatedData($request, $product), $product->id);

        if ($returnFilters !== null) {
            return redirect()->route('admin.products.incomplete', $returnFilters)->with('success', "{$product->name} was updated.");
        }

        return redirect()->route('admin.products.index')->with('success', "{$product->name} was updated.");
    }

    private function incompleteReturnFilters(Request $request): ?array
    {
        if ($request->query('return_to') !== 'incomplete') {
            return null;
        }

        $data = $request->validate([
            'return_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'return_search' => ['nullable', 'string', 'max:120'],
        ]);

        return array_filter([
            'category_id' => $data['return_category_id'] ?? null,
            'search' => $data['return_search'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $categoryId = null;
        if ($request->input('return_to') === 'incomplete') {
            $categoryId = $request->validate(['category_id' => ['nullable', 'integer', 'min:1']])['category_id'] ?? null;
        }

        $name = $product->name;
        $imagePaths = DB::transaction(function () use ($product): array {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $paths = array_filter([$product->image_path, ...($product->gallery_image_paths ?? [])]);
            $product->delete();

            return $paths;
        });

        Storage::disk('public')->delete($imagePaths);

        if ($request->input('return_to') === 'incomplete') {
            $search = $request->input('search');
            $filters = \is_string($search) && $search !== '' ? ['search' => mb_substr($search, 0, 120)] : [];
            if ($categoryId !== null) {
                $filters['category_id'] = $categoryId;
            }

            return redirect()->route('admin.products.incomplete', $filters)->with('success', "{$name} was deleted.");
        }

        return redirect()->route('admin.products.index')->with('success', "{$name} was deleted.");
    }

    public function destroyAll(): RedirectResponse
    {
        $imagePaths = DB::transaction(function (): array {
            $products = Product::query()->lockForUpdate()->get();
            $imagePaths = [];

            foreach ($products as $product) {
                foreach (array_filter([$product->image_path, ...($product->gallery_image_paths ?? [])]) as $path) {
                    $imagePaths[] = $path;
                }

                $product->delete();
            }

            return $imagePaths;
        });

        Storage::disk('public')->delete($imagePaths);

        return redirect()->route('admin.products.index')->with('success', 'All products were deleted.');
    }

    public function destroyIncomplete(): RedirectResponse
    {
        [$deletedCount, $imagePaths] = DB::transaction(function (): array {
            $deletedCount = 0;
            $deletedPaths = [];
            $retainedPaths = [];

            foreach (Product::query()->lockForUpdate()->get() as $product) {
                $paths = array_filter([$product->image_path, ...($product->gallery_image_paths ?? [])]);

                if (! \in_array(false, array_column($product->contentChecks(), 'passed'), true)) {
                    foreach ($paths as $path) {
                        $retainedPaths[$path] = true;
                    }

                    continue;
                }

                foreach ($paths as $path) {
                    $deletedPaths[$path] = true;
                }
                $product->delete();
                $deletedCount++;
            }

            return [$deletedCount, array_keys(array_diff_key($deletedPaths, $retainedPaths))];
        });

        if ($imagePaths !== [] && ! Storage::disk('public')->delete($imagePaths)) {
            return redirect()->route('admin.products.incomplete')
                ->with('error', 'Incomplete products were deleted, but some product images could not be removed.');
        }

        $message = $deletedCount === 0
            ? 'No incomplete products were found.'
            : $deletedCount.' incomplete '.($deletedCount === 1 ? 'product was' : 'products were').' deleted.';

        return redirect()->route('admin.products.incomplete')->with('success', $message);
    }

    private function saveProduct(array $data, ?int $productId = null): Product
    {
        $newPaths = [];

        try {
            [$product, $removedPaths] = DB::transaction(function () use ($data, $productId, &$newPaths): array {
                $product = $productId === null
                    ? new Product
                    : Product::query()->lockForUpdate()->findOrFail($productId);

                $previousGallery = $product->gallery_image_paths ?? [];
                $gallery = array_values(array_diff($previousGallery, $data['remove_gallery_images'] ?? []));
                $uploads = $data['gallery_images'] ?? [];
                $fourImageUploads = $data['product_images'] ?? [];

                if ($fourImageUploads !== []) {
                    $mainUpload = array_shift($fourImageUploads);
                    $data['image'] = $mainUpload;
                    $uploads = [...$fourImageUploads, ...$uploads];
                }

                if (\count($gallery) + \count($uploads) > Product::MAX_IMAGES - 1) {
                    throw ValidationException::withMessages([
                        'gallery_images' => 'Keep at most three additional images. Select an existing image to remove before adding another.',
                    ]);
                }

                $removedPaths = array_values(array_diff($previousGallery, $gallery));
                $image = $data['image'] ?? null;
                $imageUrl = $data['image_url'] ?? null;
                $removeImage = (bool) ($data['remove_image'] ?? false);
                unset($data['image'], $data['image_url'], $data['remove_image'], $data['gallery_images'], $data['product_images'], $data['remove_gallery_images']);

                if ($image || $removeImage || $imageUrl !== null) {
                    if ($product->image_path) {
                        $removedPaths[] = $product->image_path;
                    }

                    $data['image_path'] = $image ? $this->storeImage($image, $newPaths) : null;
                    $data['image_url'] = $image || $removeImage ? null : $imageUrl;
                }

                foreach ($uploads as $upload) {
                    $gallery[] = $this->storeImage($upload, $newPaths);
                }

                $product->fill($data);
                $product->gallery_image_paths = $gallery ?: null;
                $product->save();

                return [$product, $removedPaths];
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($newPaths);

            throw $exception;
        }

        Storage::disk('public')->delete($removedPaths);

        return $product;
    }

    private function storeImage(UploadedFile $image, array &$newPaths): string
    {
        $path = $image->store('products', 'public');

        if ($path === false) {
            throw new RuntimeException('The product image could not be saved.');
        }

        $newPaths[] = $path;

        return $path;
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        $maximumGalleryImages = Product::MAX_IMAGES - 1;
        $imageDimensions = 'dimensions:max_width='.Product::MAX_IMAGE_DIMENSION.',max_height='.Product::MAX_IMAGE_DIMENSION;

        return $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'name' => ['required', 'string', 'max:255', Rule::unique('products', 'name')->ignore($product)],
            'description' => ['nullable', 'string', 'max:10000'],
            'specifications' => ['nullable', 'string', 'max:10000'],
            'price' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'compare_at_price' => ['nullable', 'integer', 'gte:price', 'max:4294967295'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Product::MAX_IMAGE_SIZE_KILOBYTES, $imageDimensions],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean'],
            'product_images' => ['sometimes', 'array', 'max:4'],
            'product_images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Product::MAX_IMAGE_SIZE_KILOBYTES, $imageDimensions],
            'gallery_images' => ['sometimes', 'array', "max:{$maximumGalleryImages}"],
            'gallery_images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Product::MAX_IMAGE_SIZE_KILOBYTES, $imageDimensions],
            'remove_gallery_images' => ['sometimes', 'array'],
            'remove_gallery_images.*' => ['required', 'string', 'max:255'],
            'badge' => ['nullable', 'string', 'max:50'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_new' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]) + [
            'is_featured' => $request->boolean('is_featured'),
            'is_new' => $request->boolean('is_new'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}

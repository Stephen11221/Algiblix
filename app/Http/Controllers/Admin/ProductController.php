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
            'categories' => Category::query()->whereHas('products')->orderBy('name')->get(),
        ]);
    }

    public function updateCategoryVisibility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'is_active' => ['required', 'boolean'],
        ]);

        $category = Category::query()->findOrFail($data['category_id']);
        $isActive = (bool) $data['is_active'];
        $category->products()->update(['is_active' => $isActive]);

        $visibility = $isActive ? 'shown' : 'hidden';

        return redirect()->route('admin.products.index')
            ->with('success', "Products in {$category->name} were {$visibility}. Product visibility also depends on the category being active.");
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

    public function publishIncomplete(Request $request, Product $product): RedirectResponse
    {
        $returnFilters = $this->incompleteReturnFilters($request) ?? [];
        $published = DB::transaction(function () use ($product): bool {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $category = Category::query()->lockForUpdate()->findOrFail($product->category_id);
            if (! $category->is_active) {
                return false;
            }

            $product->is_active = true;
            $product->excluded_from_incomplete = true;
            $product->save();

            return true;
        });

        if (! $published) {
            return redirect()->route('admin.products.incomplete', $returnFilters)
                ->with('error', 'The product cannot be published while its category is hidden. Activate the category first.');
        }

        return redirect()->route('admin.products.incomplete', $returnFilters)
            ->with('success', "{$product->name} is public and excluded from incomplete review. You can restore review from its edit page.");
    }

    public function restoreIncompleteReview(Product $product): RedirectResponse
    {
        $product->excluded_from_incomplete = false;
        $product->save();

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "{$product->name} will appear in incomplete review if it has missing content. Its visibility was not changed.");
    }

    private function incompleteReturnFilters(Request $request): ?array
    {
        if ($request->query('return_to') !== 'incomplete') {
            return null;
        }

        $data = $request->validate([
            'return_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'return_search' => ['nullable', 'string', 'max:120'],
            'return_brand' => ['nullable', 'string', 'max:255'],
            'return_image_status' => ['nullable', Rule::in(['missing', 'incomplete', 'complete'])],
        ]);

        return array_filter([
            'category_id' => $data['return_category_id'] ?? null,
            'search' => $data['return_search'] ?? null,
            'brand' => $data['return_brand'] ?? null,
            'image_status' => $data['return_image_status'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $categoryId = null;
        $validated = [];
        if ($request->input('return_to') === 'incomplete') {
            $validated = $request->validate([
                'category_id' => ['nullable', 'integer', 'min:1'],
                'brand' => ['nullable', 'string', 'max:255'],
                'image_status' => ['nullable', Rule::in(['missing', 'incomplete', 'complete'])],
            ]);
            $categoryId = $validated['category_id'] ?? null;
        }

        $name = $product->name;
        $product->delete();

        if ($request->input('return_to') === 'incomplete') {
            $search = $request->input('search');
            $filters = \is_string($search) && $search !== '' ? ['search' => mb_substr($search, 0, 120)] : [];
            if ($categoryId !== null) {
                $filters['category_id'] = $categoryId;
            }
            $filters += array_filter(
                array_intersect_key($validated, array_flip(['brand', 'image_status'])),
                fn ($value) => $value !== null && $value !== '',
            );

            return redirect()->route('admin.products.incomplete', $filters)->with('success', "{$name} was moved to the archive.");
        }

        return redirect()->route('admin.products.index')->with('success', "{$name} was moved to the archive.");
    }

    public function destroyAll(): RedirectResponse
    {
        Product::query()->delete();

        return redirect()->route('admin.products.index')->with('success', 'All products were moved to the archive.');
    }

    public function destroyIncomplete(): RedirectResponse
    {
        $archivedCount = DB::transaction(function (): int {
            $archivedCount = 0;

            foreach (Product::query()->forIncompleteReview()->lockForUpdate()->get() as $product) {
                if (\in_array(false, array_column($product->contentChecks(), 'passed'), true)) {
                    $product->delete();
                    $archivedCount++;
                }
            }

            return $archivedCount;
        });

        $message = $archivedCount === 0
            ? 'No incomplete products were found.'
            : $archivedCount.' incomplete '.($archivedCount === 1 ? 'product was' : 'products were').' moved to the archive.';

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
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($product)],
            'brand' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:255'],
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
        ], [
            'name.unique' => 'This name is already used by a current or archived product.',
        ]) + [
            'is_featured' => $request->boolean('is_featured'),
            'is_new' => $request->boolean('is_new'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}

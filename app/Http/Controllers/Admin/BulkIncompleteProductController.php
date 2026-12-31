<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BulkIncompleteProductController extends Controller
{
    public function edit(Category $category): View
    {
        $products = $category->products()->forIncompleteReview()->orderBy('name')->get()
            ->filter(fn (Product $product): bool => \in_array(false, array_column($product->contentChecks(), 'passed'), true));

        return view('admin.products.incomplete-bulk', [
            'category' => $category,
            'categories' => Category::query()->orderBy('name')->get(),
            'products' => $products,
        ]);
    }

    public function update(Request $request, Category $category, Product $product): JsonResponse
    {
        $dimensions = 'dimensions:max_width='.Product::MAX_IMAGE_DIMENSION.',max_height='.Product::MAX_IMAGE_DIMENSION;
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'name' => ['required', 'string', 'max:255', Rule::unique('products', 'name')->ignore($product)],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($product)],
            'brand' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:255'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'specifications' => ['nullable', 'string', 'max:10000'],
            'description' => ['nullable', 'string', 'max:10000'],
            'image_count' => ['required', 'integer', 'min:0', 'max:'.Product::MAX_IMAGES],
            'images' => ['sometimes', 'array', 'max:'.Product::MAX_IMAGES],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Product::MAX_IMAGE_SIZE_KILOBYTES, $dimensions],
        ], [
            'name.unique' => 'This name is already used by a current or archived product.',
            'images.*.uploaded' => 'An image could not be uploaded. Check the server upload limits and try again.',
        ]);

        $images = $request->file('images', []);
        if ((int) $data['image_count'] !== \count($images)) {
            throw ValidationException::withMessages([
                'images' => 'Not all selected images were received. Check the server upload limits and try again.',
            ]);
        }

        $newPaths = [];

        try {
            $product = DB::transaction(function () use ($category, $product, $data, $images, &$newPaths): Product {
                $product = Product::query()->lockForUpdate()->findOrFail($product->id);

                abort_if((int) $product->category_id !== $category->id, 409, 'This product is no longer in the selected category. Reload the page.');
                abort_if($product->bulkEditVersion() !== $data['version'], 409, 'This product was changed elsewhere. Reload the page before editing it again.');

                foreach ($images as $image) {
                    $path = $image->store('products', 'public');
                    if ($path === false) {
                        throw new RuntimeException('The product image could not be saved.');
                    }
                    $newPaths[] = $path;
                }

                $product->fill([
                    'name' => $data['name'],
                    'category_id' => $data['category_id'],
                    'specifications' => $data['specifications'] ?? null,
                    'description' => $data['description'] ?? null,
                ] + array_intersect_key($data, array_flip(['sku', 'brand', 'model_number'])));

                if ($newPaths !== []) {
                    $product->image_path = $newPaths[0];
                    $product->image_url = null;
                    $product->gallery_image_paths = \array_slice($newPaths, 1) ?: null;
                }

                $product->save();

                return $product;
            });
        } catch (Throwable $exception) {
            if ($newPaths !== [] && ! Storage::disk('public')->delete($newPaths)) {
                report(new RuntimeException('Unable to remove images after a failed bulk product save.'));
            }

            throw $exception;
        }

        return response()->json([
            'version' => $product->bulkEditVersion(),
            'moved' => (int) $product->category_id !== $category->id,
        ]);
    }
}

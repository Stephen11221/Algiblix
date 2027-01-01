<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToReadFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

class BulkProductImageImportController extends Controller
{
    private const MAX_ARCHIVE_FILES = 301;

    public function example(): BinaryFileResponse
    {
        return response()->download(resource_path('product-image-sample.zip'), 'product-image-sample.zip', [
            'Content-Type' => 'application/zip',
        ]);
    }

    public function store(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', 'max:2048'],
            'mode' => ['required', Rule::in(['replace', 'retain'])],
            'reviewed' => ['accepted'],
        ]);

        $zip = new ZipArchive;
        if ($zip->open($data['archive']->getRealPath()) !== true) {
            throw ValidationException::withMessages(['archive' => 'The ZIP file could not be opened.']);
        }

        try {
            $images = $this->readArchive($zip);
        } finally {
            $zip->close();
        }

        $newPaths = [];
        try {
            $result = DB::transaction(function () use ($category, $images, $data, &$newPaths): array {
                $products = Product::query()->where('category_id', $category->id)
                    ->whereKey(array_keys($images))->lockForUpdate()->get()->keyBy('id');
                if ($products->count() !== \count($images)) {
                    throw ValidationException::withMessages(['archive' => 'One or more product IDs are missing, archived, or in another category. Nothing was imported.']);
                }

                $importedProductIds = [];
                $visibilityEnabledProductIds = [];
                $importedImageCount = 0;
                $skippedImages = [];
                $duplicateImages = [];
                $reusedImages = [];
                $unreadableProductIds = [];
                foreach ($images as $id => $files) {
                    $product = $products->get($id);
                    $existingGallery = $product->gallery_image_paths ?? [];
                    $hasMain = filled($product->image_path) || filled($product->image_url);
                    $availableSlots = $data['mode'] === 'retain'
                        ? max(0, Product::MAX_IMAGES - \count($existingGallery) - (int) $hasMain)
                        : Product::MAX_IMAGES;
                    if ($data['mode'] === 'retain' && $product->image_url && $availableSlots > 0) {
                        throw ValidationException::withMessages(['archive' => "Product {$id} has an external image that cannot be checked for duplicates. Replace its images or edit it first."]);
                    }

                    $existingHashes = [];
                    if ($data['mode'] === 'retain') {
                        foreach (array_filter([$product->image_path, ...$existingGallery]) as $path) {
                            try {
                                $stream = Storage::disk('public')->readStream($path);
                            } catch (UnableToReadFile $exception) {
                                if ($availableSlots > 0) {
                                    throw $exception;
                                }
                                report($exception);
                                $unreadableProductIds[$id] = $id;

                                continue;
                            }
                            if (! \is_resource($stream)) {
                                if ($availableSlots === 0) {
                                    $unreadableProductIds[$id] = $id;

                                    continue;
                                }
                                throw new RuntimeException("Cannot read an existing image for product {$id}.");
                            }
                            $hash = hash_init('sha256');
                            hash_update_stream($hash, $stream);
                            fclose($stream);
                            $existingHashes[hash_final($hash)] = true;
                        }
                    }

                    $paths = [];
                    $seenHashes = [];
                    $reusedExistingImage = false;
                    foreach ($files as $filename => $file) {
                        if (isset($existingHashes[$file['hash']]) || isset($existingHashes[$file['original_hash']])) {
                            $reusedImages[$id][] = $filename;
                            $reusedExistingImage = true;

                            continue;
                        }
                        if (isset($seenHashes[$file['hash']]) || isset($seenHashes[$file['original_hash']])) {
                            $duplicateImages[$id][] = $filename;

                            continue;
                        }
                        $seenHashes[$file['hash']] = true;
                        $seenHashes[$file['original_hash']] = true;
                        if (\count($paths) >= $availableSlots) {
                            $skippedImages[$id][] = $filename;

                            continue;
                        }
                        $path = 'products/'.Str::random(40).'.'.$file['extension'];
                        $newPaths[] = $path;
                        if (! Storage::disk('public')->put($path, $file['contents'])) {
                            throw new RuntimeException('Unable to store a product image.');
                        }
                        $paths[] = $path;
                    }

                    if ($paths === [] && ! $reusedExistingImage) {
                        continue;
                    }
                    if ($paths !== []) {
                        $importedImageCount += \count($paths);
                        if ($data['mode'] === 'replace') {
                            $product->image_path = array_shift($paths);
                            $product->image_url = null;
                            $product->gallery_image_paths = $paths ?: null;
                        } else {
                            if (! $hasMain) {
                                $product->image_path = array_shift($paths);
                            }
                            $product->gallery_image_paths = [...$existingGallery, ...$paths] ?: null;
                        }
                        $importedProductIds[] = $id;
                    }
                    $product->is_active = true;
                    $product->save();
                    $visibilityEnabledProductIds[] = $id;
                }

                return [
                    'product_ids' => $importedProductIds,
                    'visibility_enabled_product_ids' => $visibilityEnabledProductIds,
                    'image_count' => $importedImageCount,
                    'skipped_images' => $skippedImages,
                    'duplicate_images' => $duplicateImages,
                    'reused_images' => $reusedImages,
                    'unreadable_product_ids' => array_values($unreadableProductIds),
                    'category_active' => Category::query()->findOrFail($category->id)->is_active,
                ];
            });
        } catch (Throwable $exception) {
            if ($newPaths !== [] && ! Storage::disk('public')->delete($newPaths)) {
                report(new RuntimeException('Could not remove images after a failed ZIP import.'));
            }
            throw $exception;
        }

        Log::info('Product image ZIP processed.', [
            'admin_id' => $request->user()->id,
            'category_id' => $category->id,
            'product_ids' => $result['product_ids'],
            'visibility_enabled_product_ids' => $result['visibility_enabled_product_ids'],
            'image_count' => $result['image_count'],
            'skipped_images' => $result['skipped_images'],
            'duplicate_images' => $result['duplicate_images'],
            'reused_images' => $result['reused_images'],
            'unreadable_product_ids' => $result['unreadable_product_ids'],
            'mode' => $data['mode'],
        ]);

        $skippedMessage = '';
        if ($result['skipped_images'] !== []) {
            $skipped = [];
            foreach ($result['skipped_images'] as $id => $filenames) {
                $skipped[] = "product {$id}: ".implode(', ', $filenames);
            }
            $skippedMessage = ' Skipped images because of the four-image limit: '.implode('; ', $skipped).'.';
        }

        $duplicateMessage = '';
        if ($result['duplicate_images'] !== []) {
            $duplicates = [];
            foreach ($result['duplicate_images'] as $id => $filenames) {
                $duplicates[] = "product {$id}: ".implode(', ', $filenames);
            }
            $duplicateMessage = ' Skipped duplicate images: '.implode('; ', $duplicates).'.';
        }

        $reusedMessage = '';
        if ($result['reused_images'] !== []) {
            $reused = [];
            foreach ($result['reused_images'] as $id => $filenames) {
                $reused[] = "product {$id}: ".implode(', ', $filenames);
            }
            $reusedMessage = ' Reused existing images: '.implode('; ', $reused).'.';
        }

        $unreadableMessage = $result['unreadable_product_ids'] === []
            ? ''
            : ' Existing image files could not be read for products: '.implode(', ', $result['unreadable_product_ids']).'. Check their images.';

        if ($result['visibility_enabled_product_ids'] === []) {
            return redirect()->route('admin.products.incomplete', ['category_id' => $category->id])
                ->with('error', 'No images were imported.'.$duplicateMessage.$skippedMessage.$unreadableMessage);
        }

        $productCount = \count($result['product_ids']);
        $imageCount = $result['image_count'];
        $visibilityMessage = $result['category_active']
            ? ' Product visibility was enabled.'
            : ' Product visibility was enabled, but this category is hidden, so its products remain hidden.';

        $importMessage = $imageCount === 0
            ? 'No new images were imported.'
            : "Imported {$imageCount} ".Str::plural('image', $imageCount)." for {$productCount} ".Str::plural('product', $productCount).'.';

        return redirect()->route('admin.products.incomplete', ['category_id' => $category->id])
            ->with('success', "{$importMessage}{$reusedMessage}{$duplicateMessage}{$skippedMessage}{$unreadableMessage}{$visibilityMessage} Review their appearance and licences.");
    }

    private function readArchive(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ARCHIVE_FILES * 2) {
            throw ValidationException::withMessages(['archive' => 'The ZIP contains too many entries.']);
        }
        $images = [];
        $fileCount = 0;
        $totalBytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if ($entry === false) {
                throw ValidationException::withMessages(['archive' => 'The ZIP contains an unreadable entry.']);
            }
            $name = $entry['name'];
            if (preg_match('/^product-[1-9][0-9]*\\/$/D', $name)) {
                continue;
            }
            if (++$fileCount > self::MAX_ARCHIVE_FILES) {
                throw ValidationException::withMessages(['archive' => 'The ZIP contains too many files.']);
            }
            if ($name === 'manifest.csv' && $entry['size'] <= 65536) {
                continue;
            }
            if (! preg_match('~^product-([1-9][0-9]*)/([^/]+)\\.(jpg|jpeg|png|webp)$~iD', $name, $match)
                || str_contains($match[2], '\\') || preg_match('/[\\x00-\\x1f\\x7f]/', $match[2])) {
                throw ValidationException::withMessages(['archive' => 'Put JPG, PNG, or WebP images directly inside product-ID folders.']);
            }
            $id = (int) $match[1];
            if ((string) $id !== $match[1]) {
                throw ValidationException::withMessages(['archive' => 'The ZIP contains an invalid product ID.']);
            }
            $filename = $match[2].'.'.$match[3];
            if (isset($images[$id][$filename])) {
                throw ValidationException::withMessages(['archive' => "Product {$id} has a repeated image filename."]);
            }
            if (\count($images[$id] ?? []) >= Product::MAX_IMAGES) {
                throw ValidationException::withMessages(['archive' => "Product {$id} has more than four images."]);
            }
            $size = $entry['size'];
            $totalBytes += $size;
            if ($size < 1 || $size > 2 * 1024 * 1024 || $totalBytes > 32 * 1024 * 1024 || $size > max(1, $entry['comp_size']) * 200) {
                throw ValidationException::withMessages(['archive' => 'The ZIP exceeds the allowed expanded size or compression ratio.']);
            }
            $contents = $zip->getFromIndex($index, $size + 1);
            $info = \is_string($contents) ? @getimagesizefromstring($contents) : false;
            $extension = strtolower($match[3]);
            $expected = match ($extension) {
                'jpg', 'jpeg' => IMAGETYPE_JPEG,
                'png' => IMAGETYPE_PNG,
                'webp' => IMAGETYPE_WEBP,
            };
            if ($contents === false || \strlen($contents) !== $size || $info === false || $info[2] !== $expected
                || $info[0] < 1 || $info[1] < 1 || $info[0] > Product::MAX_IMAGE_DIMENSION || $info[1] > Product::MAX_IMAGE_DIMENSION
                || $info[0] * $info[1] > 12000000) {
                throw ValidationException::withMessages(['archive' => "Invalid image: {$name}."]);
            }
            if (! extension_loaded('gd')) {
                throw new RuntimeException('The GD extension is required to validate ZIP images.');
            }
            if ($expected === IMAGETYPE_WEBP && (imagetypes() & IMG_WEBP) === 0) {
                throw new RuntimeException('WebP support is required to import WebP images.');
            }
            $originalHash = hash('sha256', $contents);
            $image = @imagecreatefromstring($contents);
            if ($image === false) {
                throw ValidationException::withMessages(['archive' => "Invalid image: {$name}."]);
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);
            ob_start();
            $encoded = match ($expected) {
                IMAGETYPE_JPEG => imagejpeg($image, null, 90),
                IMAGETYPE_PNG => imagepng($image),
                IMAGETYPE_WEBP => imagewebp($image),
            };
            $contents = ob_get_clean();
            imagedestroy($image);
            if (! $encoded || $contents === false) {
                throw new RuntimeException('Could not process an image from the ZIP.');
            }
            $hash = hash('sha256', $contents);
            $images[$id][$filename] = ['contents' => $contents, 'extension' => $extension, 'hash' => $hash, 'original_hash' => $originalHash];
        }
        if ($images === []) {
            throw ValidationException::withMessages(['archive' => 'The ZIP contains no product images. Put images inside product-ID folders.']);
        }
        foreach ($images as &$files) {
            uksort($files, fn (string $first, string $second): int => strcmp(mb_strtolower($first), mb_strtolower($second)) ?: strcmp($first, $second));
        }
        unset($files);

        return $images;
    }
}

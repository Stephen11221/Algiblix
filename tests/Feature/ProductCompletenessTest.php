<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use ZipArchive;

class ProductCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_download_an_example_zip_for_product_images(): void
    {
        $product = Product::query()->create($this->productData());
        $url = '/admin/products/incomplete/images/example';

        $this->get($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete.bulk.edit', $product->category_id))
            ->assertOk()->assertSee($url);
        $response = $this->get($url)->assertOk()->assertDownload('product-image-sample.zip');

        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('Do not upload this example', $zip->getFromName('README.txt'));
        foreach (['product-123/front.png', 'product-123/side.png', 'product-456/front.png'] as $name) {
            $image = $zip->getFromName($name);
            $this->assertNotFalse($image);
            $this->assertSame(IMAGETYPE_PNG, getimagesizefromstring($image)[2]);
        }
        $zip->close();

        $this->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
            'archive' => UploadedFile::fake()->createWithContent('example.zip', file_get_contents($path)),
            'mode' => 'replace', 'reviewed' => '1',
        ])->assertSessionHasErrors('archive');
        $this->assertNull($product->fresh()->image_path);
    }

    public function test_admin_can_import_four_images_for_ten_products_from_a_reviewed_zip(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $products = collect(range(1, 10))->map(fn (int $number) => Product::query()->create([
            ...$data, 'name' => "Batch product {$number}",
        ]));
        $entries = [];
        foreach ($products as $product) {
            foreach (range(1, 4) as $position) {
                $entries["product-{$product->id}/0{$position}.png"] = $this->batchImage($position);
            }
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1',
            ])->assertRedirect(route('admin.products.incomplete', ['category_id' => $data['category_id']]))
            ->assertSessionHas('success');

        foreach ($products as $product) {
            $product->refresh();
            $this->assertCount(3, $product->gallery_image_paths);
            $disk->assertExists([$product->image_path, ...$product->gallery_image_paths]);
        }
        $disk->assertCount('products', 40);
    }

    public function test_zip_import_accepts_sixty_products(): void
    {
        Storage::fake('public');
        $data = $this->productData();
        $products = collect(range(1, 60))->map(fn (int $number) => Product::query()->create([
            ...$data, 'name' => "Capacity product {$number}",
        ]));
        $entries = [];
        foreach ($products as $product) {
            foreach (range(1, 4) as $position) {
                $entries["product-{$product->id}/0{$position}.png"] = $this->batchImage($position);
            }
        }
        $url = route('admin.products.incomplete.bulk.images', $data['category_id']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post($url, ['archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1'])
            ->assertSessionHas('success');
        Storage::disk('public')->assertCount('products', 240);
        $this->assertNotNull($products->last()->fresh()->image_path);
    }

    public function test_zip_import_sorts_arbitrary_image_names_within_each_product_folder(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create($this->productData());

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/Z detail.png" => $this->batchImage(4),
                    "product-{$product->id}/03.png" => $this->batchImage(3),
                    "product-{$product->id}/Front view.png" => $this->batchImage(2),
                    "product-{$product->id}/a.png" => $this->batchImage(1),
                ]),
                'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHas('success');

        $product->refresh();
        $paths = [$product->image_path, ...$product->gallery_image_paths];
        foreach ([3, 1, 2, 4] as $index => $imageNumber) {
            $actual = imagecreatefromstring($disk->get($paths[$index]));
            $expected = imagecreatefromstring($this->batchImage($imageNumber));
            $this->assertSame(imagecolorat($expected, 0, 0), imagecolorat($actual, 0, 0));
        }
    }

    public function test_zip_import_rejects_more_than_four_images_per_product_without_changes(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create($this->productData());
        $entries = [];
        foreach (range(1, 5) as $position) {
            $entries["product-{$product->id}/image-{$position}.png"] = $this->batchImage($position);
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHasErrors(['archive' => "Product {$product->id} has more than four images."]);

        $this->assertNull($product->fresh()->image_path);
        $disk->assertDirectoryEmpty('products');
    }

    public function test_zip_import_reports_original_filenames_for_reused_duplicate_and_skipped_images(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([
            ...$this->productData(),
            'image_path' => 'products/current.png',
            'gallery_image_paths' => ['products/one.png', 'products/two.png'],
        ]);
        $disk->put('products/current.png', $this->batchImage(1));
        $disk->put('products/one.png', $this->batchImage(4));
        $disk->put('products/two.png', $this->batchImage(5));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/top.png" => $this->batchImage(3),
                    "product-{$product->id}/front.png" => $this->batchImage(1),
                    "product-{$product->id}/side.png" => $this->batchImage(2),
                    "product-{$product->id}/back.png" => $this->batchImage(2),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 1 image for 1 product. Reused existing images: product {$product->id}: front.png. Skipped duplicate images: product {$product->id}: side.png. Skipped images because of the four-image limit: product {$product->id}: top.png. Product visibility was enabled. Review their appearance and licences.");

        $this->assertCount(3, $product->fresh()->gallery_image_paths);
    }

    public function test_zip_import_accepts_more_than_sixty_products_with_folder_entries(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $products = collect(range(1, 61))->map(fn (int $number) => Product::query()->create([
            ...$data, 'name' => "Large batch product {$number}",
        ]));
        $entries = [];
        foreach ($products as $product) {
            $entries["product-{$product->id}/"] = '';
            foreach (range(1, 4) as $position) {
                $entries["product-{$product->id}/0{$position}.png"] = $this->batchImage($position);
            }
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHas('success');

        foreach ($products as $product) {
            $product->refresh();
            $this->assertCount(3, $product->gallery_image_paths);
            $disk->assertExists([$product->image_path, ...$product->gallery_image_paths]);
        }
        $disk->assertCount('products', 244);
    }

    public function test_zip_import_rejects_archives_without_images_or_with_too_many_entries(): void
    {
        $product = Product::query()->create($this->productData());
        $url = route('admin.products.incomplete.bulk.images', $product->category_id);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->post($url, ['archive' => $this->batchZip(['manifest.csv' => 'Product ID']), 'mode' => 'replace', 'reviewed' => '1'])
            ->assertSessionHasErrors(['archive' => 'The ZIP contains no product images. Put images inside product-ID folders.']);

        $entries = [];
        foreach (range(1, 302) as $id) {
            $entries["product-{$id}/01.png"] = $this->batchImage(1);
        }
        $this->post($url, ['archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1'])
            ->assertSessionHasErrors(['archive' => 'The ZIP contains too many files.']);

        $directories = [];
        foreach (range(1, 603) as $id) {
            $directories["product-{$id}/"] = '';
        }
        $this->post($url, ['archive' => $this->batchZip($directories), 'mode' => 'replace', 'reviewed' => '1'])
            ->assertSessionHasErrors(['archive' => 'The ZIP contains too many entries.']);
        $this->assertNull($product->fresh()->image_path);
    }

    public function test_zip_import_rejects_unsafe_or_unmatched_entries_without_changes(): void
    {
        Storage::fake('public');
        $product = Product::query()->create($this->productData());
        $url = route('admin.products.incomplete.bulk.images', $product->category_id);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach ([
            ["product-{$product->id}/01.png" => $this->batchImage(1), '../escape.png' => $this->batchImage(2)],
            ["product-{$product->id}/01.png" => $this->batchImage(1), 'product-999999/01.png' => $this->batchImage(2)],
            ["product-{$product->id}/01.png" => $this->batchImage(1), "product-{$product->id}/nested/other.png" => $this->batchImage(2)],
            ["product-{$product->id}/..\\escape.png" => $this->batchImage(2)],
            ["product-{$product->id}/01.png" => 'not an image'],
        ] as $entries) {
            $this->post($url, ['archive' => $this->batchZip($entries), 'mode' => 'replace', 'reviewed' => '1'])
                ->assertSessionHasErrors('archive');
            $this->assertNull($product->fresh()->image_path);
            Storage::disk('public')->assertDirectoryEmpty('products');
        }
    }

    public function test_zip_import_requires_admin_and_review(): void
    {
        $product = Product::query()->create([...$this->productData(), 'is_active' => false]);
        $url = route('admin.products.incomplete.bulk.images', $product->category_id);
        $this->post($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post($url, ['archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]), 'mode' => 'replace'])
            ->assertSessionHasErrors('reviewed');
        $this->assertNull($product->fresh()->image_path);
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_zip_import_retains_existing_images_or_replaces_them_when_chosen(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([...$this->productData(), 'image_path' => 'products/current.png', 'is_active' => false]);
        $disk->put('products/current.png', $this->batchImage(1));
        $url = route('admin.products.incomplete.bulk.images', $product->category_id);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->post($url, ['archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]), 'mode' => 'retain', 'reviewed' => '1'])
            ->assertSessionHas('success', "No new images were imported. Reused existing images: product {$product->id}: 01.png. Product visibility was enabled. Review their appearance and licences.");
        $this->assertSame('products/current.png', $product->fresh()->image_path);
        $this->assertTrue($product->fresh()->is_active);
        $this->get(route('products.show', $product))->assertOk()->assertSee('/storage/products/current.png', false);
        $this->post($url, ['archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(2)]), 'mode' => 'retain', 'reviewed' => '1'])
            ->assertSessionHas('success');
        $product->refresh();
        $this->assertSame('products/current.png', $product->image_path);
        $this->assertCount(1, $product->gallery_image_paths);
        $this->post($url, ['archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(3)]), 'mode' => 'replace', 'reviewed' => '1'])
            ->assertSessionHas('success');
        $product->refresh();
        $this->assertNotSame('products/current.png', $product->image_path);
        $this->assertNull($product->gallery_image_paths);
        $disk->assertExists('products/current.png');
    }

    #[TestWith(['retain'])]
    #[TestWith(['replace'])]
    public function test_zip_import_enables_visibility_only_for_products_receiving_images(string $mode): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $product = Product::query()->create([...$data, 'name' => 'Imported product', 'is_active' => false]);
        $other = Product::query()->create([...$data, 'name' => 'Unchanged product', 'is_active' => false]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get(route('products.show', $product))->assertNotFound();
        $this->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
            'archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]),
            'mode' => $mode, 'reviewed' => '1',
        ])->assertSessionHas('success', 'Imported 1 image for 1 product. Product visibility was enabled. Review their appearance and licences.');

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertFalse($other->fresh()->is_active);
        $disk->assertExists($product->image_path);
        $this->get(route('products.show', $product))->assertOk();
        $this->get(route('products.show', $other))->assertNotFound();
        $this->get(route('admin.products.incomplete'))->assertOk()->assertSeeText('Imported product');
    }

    public function test_zip_import_keeps_hidden_categories_hidden_and_reports_it(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([...$this->productData(), 'is_active' => false]);
        $product->category->update(['is_active' => false]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]),
                'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHas('success', 'Imported 1 image for 1 product. Product visibility was enabled, but this category is hidden, so its products remain hidden. Review their appearance and licences.');

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertFalse($product->category->is_active);
        $disk->assertExists($product->image_path);
        $this->get(route('products.show', $product))->assertNotFound();
    }

    public function test_zip_import_fills_available_slots_and_reports_skipped_images(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $full = Product::query()->create([
            ...$data, 'name' => 'Full product', 'image_path' => 'products/full-main.png', 'is_active' => false,
            'gallery_image_paths' => ['products/full-1.png', 'products/full-2.png', 'products/full-3.png'],
        ]);
        $partial = Product::query()->create([
            ...$data, 'name' => 'Partial product', 'image_path' => 'products/partial-main.png', 'is_active' => false,
            'gallery_image_paths' => ['products/partial-gallery.png'],
        ]);
        $empty = Product::query()->create([...$data, 'name' => 'Empty product', 'is_active' => false]);
        $disk->put('products/full-main.png', $this->batchImage(3));
        $disk->put('products/full-1.png', $this->batchImage(4));
        $disk->put('products/full-2.png', $this->batchImage(5));
        $disk->put('products/full-3.png', $this->batchImage(6));
        $disk->put('products/partial-main.png', $this->batchImage(3));
        $disk->put('products/partial-gallery.png', $this->batchImage(4));
        $entries = [
            "product-{$full->id}/01.png" => $this->batchImage(1),
            "product-{$full->id}/02.png" => $this->batchImage(2),
            "product-{$empty->id}/01.png" => $this->batchImage(1),
        ];
        foreach (range(1, 4) as $position) {
            $entries["product-{$partial->id}/0{$position}.png"] = $this->batchImage($position);
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip($entries), 'mode' => 'retain', 'reviewed' => '1',
            ])
            ->assertRedirect(route('admin.products.incomplete', ['category_id' => $data['category_id']]))
            ->assertSessionHas('success', "Imported 3 images for 2 products. Reused existing images: product {$partial->id}: 03.png, 04.png. Skipped images because of the four-image limit: product {$full->id}: 01.png, 02.png. Product visibility was enabled. Review their appearance and licences.");

        $this->assertSame('products/full-main.png', $full->fresh()->image_path);
        $this->assertFalse($full->fresh()->is_active);
        $this->assertSame(['products/full-1.png', 'products/full-2.png', 'products/full-3.png'], $full->fresh()->gallery_image_paths);
        $partial->refresh();
        $this->assertTrue($partial->is_active);
        $this->assertTrue($empty->fresh()->is_active);
        $this->assertSame('products/partial-main.png', $partial->image_path);
        $this->assertCount(3, $partial->gallery_image_paths);
        $this->assertSame('products/partial-gallery.png', $partial->gallery_image_paths[0]);
        foreach ([1, 2] as $position) {
            $actual = imagecreatefromstring($disk->get($partial->gallery_image_paths[$position]));
            $expected = imagecreatefromstring($this->batchImage($position));
            $this->assertSame(imagecolorat($expected, 0, 0), imagecolorat($actual, 0, 0));
        }
        $disk->assertExists([$partial->gallery_image_paths[1], $partial->gallery_image_paths[2], $empty->fresh()->image_path]);
        $disk->assertCount('products', 9);
    }

    public function test_zip_import_skips_duplicates_before_filling_available_slots(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $product = Product::query()->create([
            ...$data, 'name' => 'Partially filled', 'image_path' => 'products/main.png', 'is_active' => false,
            'gallery_image_paths' => ['products/third.png', 'products/fourth.png'],
        ]);
        $other = Product::query()->create([...$data, 'name' => 'Other product', 'is_active' => false]);
        $disk->put('products/main.png', $this->batchImage(1));
        $disk->put('products/third.png', $this->batchImage(3));
        $disk->put('products/fourth.png', $this->batchImage(4));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/01.png" => $this->batchImage(1),
                    "product-{$product->id}/02.png" => $this->batchImage(2),
                    "product-{$product->id}/03.png" => $this->batchImage(2),
                    "product-{$product->id}/04.png" => $this->batchImage(5),
                    "product-{$other->id}/01.png" => $this->batchImage(2),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 2 images for 2 products. Reused existing images: product {$product->id}: 01.png. Skipped duplicate images: product {$product->id}: 03.png. Skipped images because of the four-image limit: product {$product->id}: 04.png. Product visibility was enabled. Review their appearance and licences.");

        $product->refresh();
        $this->assertSame('products/main.png', $product->image_path);
        $this->assertCount(3, $product->gallery_image_paths);
        $actual = imagecreatefromstring($disk->get($product->gallery_image_paths[2]));
        $expected = imagecreatefromstring($this->batchImage(2));
        $this->assertSame(imagecolorat($expected, 0, 0), imagecolorat($actual, 0, 0));
        $this->assertTrue($product->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $disk->assertExists([$product->gallery_image_paths[2], $other->fresh()->image_path]);
        $disk->assertCount('products', 5);
    }

    public function test_zip_replace_skips_duplicate_images_without_discarding_the_unique_ones(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([...$this->productData(), 'image_path' => 'products/existing.png']);
        $disk->put('products/existing.png', $this->batchImage(1));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/01.png" => $this->batchImage(1),
                    "product-{$product->id}/02.png" => $this->batchImage(1),
                    "product-{$product->id}/03.png" => $this->batchImage(2),
                ]),
                'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 2 images for 1 product. Skipped duplicate images: product {$product->id}: 02.png. Product visibility was enabled. Review their appearance and licences.");

        $product->refresh();
        $this->assertNotSame('products/existing.png', $product->image_path);
        $this->assertCount(1, $product->gallery_image_paths);
        $disk->assertExists([$product->image_path, ...$product->gallery_image_paths, 'products/existing.png']);
        $disk->assertCount('products', 3);
    }

    public function test_zip_import_reuses_existing_images_and_continues_with_other_products(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $duplicate = Product::query()->create([
            ...$data, 'name' => 'Duplicate product', 'image_path' => 'products/current.png', 'is_active' => false,
        ]);
        $other = Product::query()->create([...$data, 'name' => 'Other product', 'is_active' => false]);
        $disk->put('products/current.png', $this->batchImage(1));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip([
                    "product-{$duplicate->id}/01.png" => $this->batchImage(1),
                    "product-{$other->id}/01.png" => $this->batchImage(2),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 1 image for 1 product. Reused existing images: product {$duplicate->id}: 01.png. Product visibility was enabled. Review their appearance and licences.");

        $this->assertSame('products/current.png', $duplicate->fresh()->image_path);
        $this->assertTrue($duplicate->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $this->get(route('products.show', $duplicate))->assertOk()->assertSee('/storage/products/current.png', false);
        $disk->assertExists($other->fresh()->image_path);
        $disk->assertCount('products', 2);
    }

    public function test_zip_import_reuses_images_for_a_full_product_without_adding_copies(): void
    {
        $disk = Storage::fake('public');
        $gallery = ['products/one.png', 'products/two.png', 'products/three.png'];
        $product = Product::query()->create([
            ...$this->productData(), 'image_path' => 'products/main.png', 'gallery_image_paths' => $gallery, 'is_active' => false,
        ]);
        $disk->put('products/main.png', $this->batchImage(1));
        foreach ($gallery as $index => $path) {
            $disk->put($path, $this->batchImage($index + 2));
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/01.png" => $this->batchImage(3),
                    "product-{$product->id}/02.png" => $this->batchImage(5),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "No new images were imported. Reused existing images: product {$product->id}: 01.png. Skipped images because of the four-image limit: product {$product->id}: 02.png. Product visibility was enabled. Review their appearance and licences.");

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertSame('products/main.png', $product->image_path);
        $this->assertSame($gallery, $product->gallery_image_paths);
        $disk->assertCount('products', 4);
        $this->get(route('products.show', $product))->assertOk()
            ->assertSee('/storage/products/main.png', false)
            ->assertSee('/storage/products/two.png', false);
    }

    public function test_zip_import_reuses_existing_images_for_ten_products(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $entries = [];
        $products = collect(range(1, 10))->map(function (int $number) use ($data, $disk, &$entries): Product {
            $main = "products/reused-{$number}-main.png";
            $gallery = "products/reused-{$number}-gallery.png";
            $product = Product::query()->create([
                ...$data, 'name' => "Reused product {$number}", 'is_active' => false,
                'image_path' => $main, 'gallery_image_paths' => [$gallery],
            ]);
            $disk->put($main, $this->batchImage(1));
            $disk->put($gallery, $this->batchImage(2));
            $entries["product-{$product->id}/01.png"] = $this->batchImage(1);
            $entries["product-{$product->id}/02.png"] = $this->batchImage(2);

            return $product;
        });

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip($entries), 'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'No new images were imported. Reused existing images:'));

        foreach ($products as $product) {
            $product->refresh();
            $this->assertTrue($product->is_active);
            $this->assertCount(1, $product->gallery_image_paths);
            $this->get(route('products.show', $product))->assertOk()
                ->assertSee('/storage/'.$product->image_path, false)
                ->assertSee('/storage/'.$product->gallery_image_paths[0], false);
        }
        $disk->assertCount('products', 20);
    }

    public function test_reused_images_do_not_make_a_hidden_category_public(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([
            ...$this->productData(), 'image_path' => 'products/current.png', 'is_active' => false,
        ]);
        $product->category->update(['is_active' => false]);
        $disk->put('products/current.png', $this->batchImage(1));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "No new images were imported. Reused existing images: product {$product->id}: 01.png. Product visibility was enabled, but this category is hidden, so its products remain hidden. Review their appearance and licences.");

        $this->assertTrue($product->fresh()->is_active);
        $this->assertFalse($product->category->fresh()->is_active);
        $disk->assertCount('products', 1);
        $this->get(route('products.show', $product))->assertNotFound();
    }

    public function test_unreadable_images_for_a_full_product_do_not_block_other_products(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $full = Product::query()->create([
            ...$data, 'name' => 'Unavailable images', 'image_path' => 'products/missing-main.png', 'is_active' => false,
            'gallery_image_paths' => ['products/missing-one.png', 'products/missing-two.png', 'products/missing-three.png'],
        ]);
        $other = Product::query()->create([...$data, 'name' => 'Valid images', 'is_active' => false]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip([
                    "product-{$full->id}/01.png" => $this->batchImage(1),
                    "product-{$other->id}/01.png" => $this->batchImage(2),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 1 image for 1 product. Skipped images because of the four-image limit: product {$full->id}: 01.png. Existing image files could not be read for products: {$full->id}. Check their images. Product visibility was enabled. Review their appearance and licences.");

        $this->assertFalse($full->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $disk->assertExists($other->fresh()->image_path);
        $disk->assertCount('products', 1);
    }

    public function test_zip_import_reports_when_all_images_are_skipped_for_full_products(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create([
            ...$this->productData(), 'image_url' => 'https://example.com/image.jpg', 'is_active' => false,
            'gallery_image_paths' => ['products/one.jpg', 'products/two.jpg', 'products/three.jpg'],
        ]);
        foreach (['products/one.jpg', 'products/two.jpg', 'products/three.jpg'] as $index => $path) {
            $disk->put($path, $this->batchImage($index + 2));
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('error', "No images were imported. Skipped images because of the four-image limit: product {$product->id}: 01.png.")
            ->assertSessionMissing('success');

        $this->assertSame('https://example.com/image.jpg', $product->fresh()->image_url);
        $this->assertFalse($product->fresh()->is_active);
        $this->assertSame(['products/one.jpg', 'products/two.jpg', 'products/three.jpg'], $product->fresh()->gallery_image_paths);
        $disk->assertCount('products', 3);
    }

    public function test_zip_import_fills_a_missing_featured_image_without_replacing_the_gallery(): void
    {
        $disk = Storage::fake('public');
        $gallery = ['products/one.png', 'products/two.png', 'products/three.png'];
        $product = Product::query()->create([...$this->productData(), 'gallery_image_paths' => $gallery]);
        foreach ($gallery as $index => $path) {
            $disk->put($path, $this->batchImage($index + 2));
        }

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $this->batchZip([
                    "product-{$product->id}/01.png" => $this->batchImage(1),
                    "product-{$product->id}/02.png" => $this->batchImage(2),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHas('success', "Imported 1 image for 1 product. Reused existing images: product {$product->id}: 02.png. Product visibility was enabled. Review their appearance and licences.");

        $product->refresh();
        $this->assertSame($gallery, $product->gallery_image_paths);
        $disk->assertExists([$product->image_path, ...$gallery]);
        $disk->assertCount('products', 4);
    }

    public function test_zip_import_rejects_files_over_two_megabytes(): void
    {
        $product = Product::query()->create($this->productData());
        $file = $this->batchZip(["product-{$product->id}/01.png" => $this->batchImage(1)])->size(2049);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $product->category_id), [
                'archive' => $file, 'mode' => 'replace', 'reviewed' => '1',
            ])->assertSessionHasErrors('archive');
        $this->assertNull($product->fresh()->image_path);
    }

    public function test_zip_import_rolls_back_earlier_products_if_a_later_product_has_an_external_image(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $first = Product::query()->create([...$data, 'name' => 'First batch product', 'is_active' => false]);
        $second = Product::query()->create([...$data, 'name' => 'Second batch product', 'image_url' => 'https://example.com/image.jpg', 'is_active' => false]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.products.incomplete.bulk.images', $data['category_id']), [
                'archive' => $this->batchZip([
                    "product-{$first->id}/01.png" => $this->batchImage(2),
                    "product-{$second->id}/01.png" => $this->batchImage(1),
                ]),
                'mode' => 'retain', 'reviewed' => '1',
            ])->assertSessionHasErrors(['archive' => "Product {$second->id} has an external image that cannot be checked for duplicates. Replace its images or edit it first."]);

        $this->assertNull($first->fresh()->image_path);
        $this->assertFalse($first->fresh()->is_active);
        $this->assertFalse($second->fresh()->is_active);
        $this->assertSame('https://example.com/image.jpg', $second->fresh()->image_url);
        $disk->assertDirectoryEmpty('products');
    }

    private function batchImage(int $position): string
    {
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, imagecolorallocate($image, $position * 40, 20, 10));
        ob_start();
        imagepng($image);
        imagedestroy($image);

        return ob_get_clean();
    }

    private function batchZip(array $entries): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'batch-zip-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        try {
            return UploadedFile::fake()->createWithContent('images.zip', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_incomplete_product_report_requires_admin_access(): void
    {
        $url = route('admin.products.incomplete');

        $this->get($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_admin_can_publish_and_restore_review_without_changing_product_content(): void
    {
        $data = $this->productData();
        $product = Product::query()->create([
            ...$data, 'name' => 'Approved product', 'brand' => 'Acme', 'is_active' => false,
            'description' => 'Short description', 'specifications' => 'Short specifications',
        ]);
        $other = Product::query()->create([...$data, 'name' => 'Still incomplete']);
        $filters = ['category_id' => $data['category_id'], 'search' => 'Approved', 'brand' => 'Acme', 'image_status' => 'missing'];
        $publish = route('admin.products.incomplete.publish', [
            'product' => $product, 'return_to' => 'incomplete', 'return_category_id' => $data['category_id'],
            'return_search' => 'Approved', 'return_brand' => 'Acme', 'return_image_status' => 'missing',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get(route('products.show', $product))->assertNotFound();
        $this->get(route('admin.products.incomplete', $filters))->assertOk()->assertSeeText('Publish');
        $this->patch($publish)
            ->assertRedirect(route('admin.products.incomplete', $filters))
            ->assertSessionHas('success', "{$product->name} is public and excluded from incomplete review. You can restore review from its edit page.");

        $this->assertDatabaseHas('products', [
            'id' => $product->id, 'is_active' => true, 'excluded_from_incomplete' => true,
            'description' => 'Short description', 'specifications' => 'Short specifications', 'image_path' => null,
        ]);
        $this->get(route('products.show', $product))->assertOk()->assertSeeText('Approved product');
        $this->get(route('admin.products.incomplete'))
            ->assertOk()->assertDontSeeText('Approved product')->assertSeeText('Audit category (1 incomplete)');
        $this->get(route('admin.products.incomplete', $filters))
            ->assertOk()->assertDontSeeText('Approved product')->assertSeeText('Audit category (1 incomplete)');
        $this->get(route('admin.products.incomplete.bulk.edit', $data['category_id']))
            ->assertOk()->assertDontSeeText('Approved product')->assertSeeText('Still incomplete');

        $this->delete(route('admin.products.destroy-incomplete'))->assertSessionHas('success');
        $this->assertNotSoftDeleted($product);
        $this->assertSoftDeleted($other);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSeeText('Return to incomplete review');
        $this->patch(route('admin.products.incomplete.restore-review', $product))
            ->assertRedirect(route('admin.products.edit', $product));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => true, 'excluded_from_incomplete' => false]);
        $this->get(route('admin.products.incomplete'))->assertOk()->assertSeeText('Approved product');
        $this->get(route('products.show', $product))->assertOk();
    }

    public function test_publishing_is_rejected_if_the_category_is_hidden(): void
    {
        $product = Product::query()->create([...$this->productData(), 'is_active' => false]);
        $product->category->update(['is_active' => false]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('admin.products.incomplete.publish', $product))
            ->assertRedirect(route('admin.products.incomplete'))
            ->assertSessionHas('error', 'The product cannot be published while its category is hidden. Activate the category first.');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => false, 'excluded_from_incomplete' => false]);
        $this->assertFalse($product->category->fresh()->is_active);
        $this->get(route('products.show', $product))->assertNotFound();
    }

    public function test_invalid_return_filters_do_not_publish_an_incomplete_product(): void
    {
        $product = Product::query()->create([...$this->productData(), 'is_active' => false]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('admin.products.incomplete.publish', [
                'product' => $product, 'return_to' => 'incomplete', 'return_image_status' => 'invalid',
            ]))->assertSessionHasErrors('return_image_status');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => false, 'excluded_from_incomplete' => false]);
    }

    public function test_publishing_and_restoring_review_require_admin_and_exclude_archived_products(): void
    {
        $product = Product::query()->create([...$this->productData(), 'is_active' => false]);
        $publish = route('admin.products.incomplete.publish', $product);
        $restore = route('admin.products.incomplete.restore-review', $product);

        $this->patch($publish)->assertRedirect(route('admin.login'));
        $this->patch($restore)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->patch($publish)->assertForbidden();
        $this->patch($restore)->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => false, 'excluded_from_incomplete' => false]);

        $product->delete();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->patch($publish)->assertNotFound();
        $this->patch($restore)->assertNotFound();
    }

    #[TestWith([150, 270, 3, true])]
    #[TestWith([240, 300, 4, true])]
    #[TestWith([149, 280, 3, false])]
    #[TestWith([241, 280, 3, false])]
    #[TestWith([150, 269, 3, false])]
    #[TestWith([150, 301, 3, false])]
    #[TestWith([150, 280, 2, false])]
    #[TestWith([150, 280, 5, false])]
    public function test_report_only_displays_products_that_miss_a_requirement(int $specifications, int $description, int $images, bool $complete): void
    {
        $product = Product::query()->create([
            ...$this->productData(),
            'specifications' => str_repeat('USB-C ', $specifications),
            'description' => str_repeat('Reliable ', $description),
            'image_url' => 'https://example.com/main.jpg',
            'gallery_image_paths' => array_map(fn (int $number) => "products/image-{$number}.jpg", range(1, $images - 1)),
        ]);

        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete'))
            ->assertOk();

        if ($complete) {
            $response->assertDontSee($product->name)->assertSee('No products need incomplete review.');
        } else {
            $response->assertSee($product->name)->assertSee('Needs review');
        }
    }

    public function test_incomplete_report_shows_the_total_remaining_products_across_pages(): void
    {
        $category = Category::query()->create(['name' => 'Audit category', 'slug' => 'audit-category']);

        foreach (range(1, 13) as $number) {
            Product::query()->create([
                'category_id' => $category->id,
                'name' => "Incomplete product {$number}",
                'price' => 100,
                'stock_quantity' => 1,
                'is_active' => true,
            ]);
        }

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Complete product',
            'price' => 100,
            'stock_quantity' => 1,
            'specifications' => str_repeat('USB-C ', 150),
            'description' => str_repeat('Reliable ', 280),
            'image_url' => 'https://example.com/main.jpg',
            'gallery_image_paths' => ['products/second.jpg', 'products/third.jpg'],
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete'))
            ->assertOk()
            ->assertSeeText('13 incomplete products remaining');
    }

    public function test_report_filters_incomplete_products_by_brand_and_image_status(): void
    {
        $data = $this->productData();
        Product::query()->create([...$data, 'name' => 'Acme missing images', 'brand' => 'Acme']);
        Product::query()->create([...$data, 'name' => 'Acme one image', 'brand' => 'Acme', 'image_url' => 'https://example.com/image.jpg']);
        Product::query()->create([...$data, 'name' => 'Acme enough images', 'brand' => 'Acme', 'image_url' => 'https://example.com/image.jpg', 'gallery_image_paths' => ['a.jpg', 'b.jpg']]);
        Product::query()->create([...$data, 'name' => 'Other missing images', 'brand' => 'Other']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get(route('admin.products.incomplete', ['brand' => 'Acme', 'image_status' => 'missing']))
            ->assertOk()->assertSeeText('Acme missing images')
            ->assertDontSeeText('Acme one image')->assertDontSeeText('Other missing images');
        $this->get(route('admin.products.incomplete', ['brand' => 'Acme', 'image_status' => 'incomplete']))
            ->assertOk()->assertSeeText('Acme missing images')->assertSeeText('Acme one image')
            ->assertDontSeeText('Acme enough images');
        $this->get(route('admin.products.incomplete', ['brand' => 'Acme', 'image_status' => 'complete']))
            ->assertOk()->assertSeeText('Acme enough images')->assertDontSeeText('Acme one image');
        $this->get(route('admin.products.incomplete', ['image_status' => 'invalid']))
            ->assertSessionHasErrors('image_status');
    }

    public function test_product_identifiers_are_editable_and_sku_is_unique_even_for_archived_products(): void
    {
        $product = Product::query()->create([...$this->productData(), 'sku' => 'EXISTING-SKU']);
        $product->delete();
        $other = Product::query()->create([
            'name' => 'Another product', 'category_id' => $product->category_id,
            'price' => 100, 'stock_quantity' => 1,
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $input = ['name' => $other->name, 'category_id' => $other->category_id, 'price' => 100,
            'stock_quantity' => 1, 'sku' => 'NEW-SKU', 'brand' => 'Acme', 'model_number' => 'T800'];

        $this->put(route('admin.products.update', $other), $input)->assertRedirect(route('admin.products.index'));
        $this->assertDatabaseHas('products', ['id' => $other->id, 'sku' => 'NEW-SKU', 'brand' => 'Acme', 'model_number' => 'T800']);
        $this->from(route('admin.products.edit', $other))
            ->put(route('admin.products.update', $other), [...$input, 'sku' => 'EXISTING-SKU'])
            ->assertSessionHasErrors('sku');
        $this->assertDatabaseHas('products', ['id' => $other->id, 'sku' => 'NEW-SKU']);
    }

    public function test_bulk_editor_saves_identifiers_and_rejects_stale_identifier_changes(): void
    {
        $product = Product::query()->create($this->productData());
        $url = route('admin.products.incomplete.bulk.update', [$product->category_id, $product]);
        $input = ['version' => $product->bulkEditVersion(), 'name' => $product->name,
            'category_id' => $product->category_id, 'image_count' => 0,
            'sku' => 'SKU-42', 'brand' => 'Acme', 'model_number' => 'T800'];
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->postJson($url, $input)->assertOk();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'sku' => 'SKU-42', 'brand' => 'Acme', 'model_number' => 'T800']);
        $this->postJson($url, $input)->assertStatus(409);
    }

    public function test_invalid_incomplete_report_return_filters_do_not_delete_a_product(): void
    {
        $product = Product::query()->create($this->productData());
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->delete(route('admin.products.destroy', $product), ['return_to' => 'incomplete', 'image_status' => 'invalid'])
            ->assertSessionHasErrors('image_status');
        $this->assertNotSoftDeleted($product);
    }

    public function test_category_filter_shows_only_categories_with_incomplete_products_and_their_counts(): void
    {
        $data = $this->productData();
        $secondCategory = Category::query()->create(['name' => 'Second category', 'slug' => 'second-category']);
        $completeCategory = Category::query()->create(['name' => 'Complete only', 'slug' => 'complete-only']);
        Category::query()->create(['name' => 'Empty category', 'slug' => 'empty-category']);
        $completeContent = [
            'specifications' => str_repeat('USB-C ', 150),
            'description' => str_repeat('Reliable ', 280),
            'image_url' => 'https://example.com/main.jpg',
            'gallery_image_paths' => ['products/second.jpg', 'products/third.jpg'],
        ];

        foreach (range(1, 13) as $number) {
            Product::query()->create([...$data, 'name' => "Matching product {$number}", 'is_active' => false]);
        }
        Product::query()->create([...$data, ...$completeContent, 'name' => 'Complete in mixed category']);
        Product::query()->create([...$data, ...$completeContent, 'name' => 'Missing images', 'category_id' => $secondCategory->id, 'gallery_image_paths' => []]);
        Product::query()->create([...$data, ...$completeContent, 'name' => 'Complete elsewhere', 'category_id' => $completeCategory->id]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete'))
            ->assertOk()
            ->assertSeeText('Audit category (13 incomplete)')
            ->assertSeeText('Second category (1 incomplete)')
            ->assertDontSeeText('Complete only')
            ->assertDontSeeText('Empty category');

        $this->get(route('admin.products.incomplete', ['search' => 'Matching']))
            ->assertOk()
            ->assertSeeText('Audit category (13 incomplete)')
            ->assertSeeText('Second category (1 incomplete)')
            ->assertDontSeeText('Complete only');
    }

    public function test_selected_category_remains_visible_after_its_products_become_complete(): void
    {
        $data = $this->productData();
        Product::query()->create([
            ...$data,
            'specifications' => str_repeat('USB-C ', 150),
            'description' => str_repeat('Reliable ', 280),
            'image_url' => 'https://example.com/main.jpg',
            'gallery_image_paths' => ['products/second.jpg', 'products/third.jpg'],
        ]);
        Category::query()->create(['name' => 'Unselected empty', 'slug' => 'unselected-empty']);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete', ['category_id' => $data['category_id']]))
            ->assertOk()
            ->assertSee('value="'.$data['category_id'].'" selected', false)
            ->assertSeeText('Audit category (0 incomplete)')
            ->assertDontSeeText('Unselected empty')
            ->assertSeeText('No incomplete products found on this page.');
    }

    public function test_admin_can_filter_by_category_and_edit_every_incomplete_product_in_that_category(): void
    {
        $data = $this->productData();
        $category = Category::query()->findOrFail($data['category_id']);
        $otherCategory = Category::query()->create(['name' => 'Other category', 'slug' => 'other-category']);
        foreach (range(1, 13) as $number) {
            Product::query()->create([...$data, 'name' => "Selected product {$number}"]);
        }
        Product::query()->create([...$data, 'name' => 'Other category product', 'category_id' => $otherCategory->id]);
        Product::query()->create([
            ...$data,
            'name' => 'Complete category product',
            'specifications' => str_repeat('USB-C ', 150),
            'description' => str_repeat('Reliable ', 280),
            'image_url' => 'https://example.com/main.jpg',
            'gallery_image_paths' => ['products/second.jpg', 'products/third.jpg'],
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete', ['category_id' => $category->id, 'search' => 'Selected']))
            ->assertOk()
            ->assertSeeText('13 incomplete products remaining')
            ->assertSee('category_id='.$category->id, false)
            ->assertSee(route('admin.products.incomplete.bulk.edit', $category), false)
            ->assertDontSee('Other category product');

        $this->get(route('admin.products.incomplete.bulk.edit', $category))
            ->assertOk()
            ->assertSee('Selected product 1')
            ->assertSee('Selected product 13')
            ->assertDontSee('Other category product')
            ->assertDontSee('Complete category product')
            ->assertSeeText('13 incomplete products in this category.');
    }

    public function test_bulk_editor_selects_only_the_first_sixty_products_for_image_search(): void
    {
        $data = $this->productData();
        $products = collect(range(1, 61))->map(fn (int $number) => Product::query()->create([
            ...$data, 'name' => sprintf('Batch product %02d', $number),
        ]));

        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete.bulk.edit', $data['category_id']))
            ->assertOk()
            ->assertSee('data-search-product="'.$products->first()->id.'" checked', false)
            ->assertDontSee('data-search-product="'.$products->last()->id.'" checked', false);

        $this->assertSame(61, substr_count($response->getContent(), 'data-search-product='));
        $this->assertSame(60, preg_match_all('/data-search-product="\d+" checked\b/', $response->getContent()));
    }

    public function test_single_product_edit_returns_to_the_selected_incomplete_category_and_search(): void
    {
        $product = Product::query()->create($this->productData());
        $otherCategory = Category::query()->create(['name' => 'Destination', 'slug' => 'destination']);
        $filters = ['category_id' => $product->category_id, 'search' => 'reviewed'];
        $returnParameters = ['return_to' => 'incomplete', 'return_category_id' => $product->category_id, 'return_search' => 'reviewed'];
        $reportUrl = route('admin.products.incomplete', $filters);
        $editUrl = route('admin.products.edit', ['product' => $product] + $returnParameters);
        $updateUrl = route('admin.products.update', ['product' => $product] + $returnParameters);
        $data = $product->only('name', 'price', 'category_id', 'stock_quantity', 'is_active');

        $report = $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get($reportUrl)
            ->assertOk();
        $this->assertSame(2, substr_count($report->getContent(), e($editUrl)));

        $this->get($editUrl)->assertOk()
            ->assertSee('action="'.e($updateUrl).'"', false)
            ->assertSee('href="'.e($reportUrl).'"', false);

        $this->from($editUrl)->put($updateUrl, [...$data, 'name' => ''])
            ->assertRedirect($editUrl)
            ->assertSessionHasErrors('name');

        $this->put($updateUrl, [...$data, 'name' => 'Updated product', 'category_id' => $otherCategory->id])
            ->assertRedirect($reportUrl)
            ->assertSessionHas('success', 'Updated product was updated.');
        $this->assertSame($otherCategory->id, $product->refresh()->category_id);
    }

    public function test_single_product_edit_from_the_unfiltered_incomplete_report_returns_to_that_report(): void
    {
        $product = Product::query()->create($this->productData());
        $updateUrl = route('admin.products.update', ['product' => $product, 'return_to' => 'incomplete']);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put($updateUrl, $product->only('name', 'price', 'category_id', 'stock_quantity', 'is_active'))
            ->assertRedirect(route('admin.products.incomplete'));
    }

    public function test_bulk_editor_and_save_require_admin_access(): void
    {
        $product = Product::query()->create($this->productData());
        $edit = route('admin.products.incomplete.bulk.edit', $product->category_id);
        $update = route('admin.products.incomplete.bulk.update', [$product->category_id, $product]);

        $this->get($edit)->assertRedirect(route('admin.login'));
        $this->post($update)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($edit)->assertForbidden();
        $this->post($update)->assertForbidden();
    }

    public function test_bulk_save_replaces_images_and_preserves_other_products_and_fields(): void
    {
        $disk = Storage::fake('public');
        $data = $this->productData();
        $product = Product::query()->create([...$data, 'image_path' => 'products/shared.jpg', 'gallery_image_paths' => ['products/old.jpg']]);
        $other = Product::query()->create([...$data, 'name' => 'Other product', 'image_path' => 'products/shared.jpg']);
        $newCategory = Category::query()->create(['name' => 'Destination', 'slug' => 'destination']);
        $disk->put('products/shared.jpg', 'shared');
        $disk->put('products/old.jpg', 'old');

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->postJson(route('admin.products.incomplete.bulk.update', [$product->category_id, $product]), [
                'version' => $product->bulkEditVersion(),
                'name' => 'Updated product',
                'category_id' => $newCategory->id,
                'specifications' => 'Updated specifications',
                'description' => 'Updated description',
                'image_count' => 3,
                'images' => [UploadedFile::fake()->image('main.jpg'), UploadedFile::fake()->image('side.jpg'), UploadedFile::fake()->image('back.jpg')],
            ])->assertOk()->assertJsonPath('moved', true);

        $product->refresh();
        $this->assertSame('Updated product', $product->name);
        $this->assertSame($newCategory->id, $product->category_id);
        $this->assertSame('Updated specifications', $product->specifications);
        $this->assertSame('Updated description', $product->description);
        $this->assertSame(100, $product->price);
        $this->assertCount(2, $product->gallery_image_paths);
        $this->assertNotSame('products/shared.jpg', $product->image_path);
        $disk->assertExists([$product->image_path, ...$product->gallery_image_paths, 'products/shared.jpg', 'products/old.jpg']);
        $this->assertSame('products/shared.jpg', $other->refresh()->image_path);
    }

    public function test_bulk_save_preserves_images_without_uploads_and_allows_partial_saves(): void
    {
        $data = $this->productData();
        $first = Product::query()->create([...$data, 'image_url' => 'https://example.com/main.jpg']);
        $second = Product::query()->create([...$data, 'name' => 'Second product']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->postJson(route('admin.products.incomplete.bulk.update', [$first->category_id, $first]), [
            'version' => $first->bulkEditVersion(),
            'name' => 'Saved product',
            'category_id' => $first->category_id,
            'specifications' => 'New specs',
            'description' => 'New description',
            'image_count' => 0,
        ])->assertOk()->assertJsonPath('moved', false);

        $this->postJson(route('admin.products.incomplete.bulk.update', [$second->category_id, $second]), [
            'version' => $second->bulkEditVersion(),
            'name' => '',
            'category_id' => $second->category_id,
            'image_count' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertSame('Saved product', $first->refresh()->name);
        $this->assertSame('https://example.com/main.jpg', $first->image_url);
        $this->assertSame('Second product', $second->refresh()->name);
    }

    public function test_bulk_save_rejects_missing_or_invalid_uploads_without_changing_the_product(): void
    {
        Storage::fake('public');
        $product = Product::query()->create($this->productData());
        $url = route('admin.products.incomplete.bulk.update', [$product->category_id, $product]);
        $data = [
            'version' => $product->bulkEditVersion(),
            'name' => 'Changed product',
            'category_id' => $product->category_id,
            'image_count' => 2,
            'images' => [UploadedFile::fake()->image('one.jpg')],
        ];
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->postJson($url, $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('images');

        $data['image_count'] = 1;
        $data['images'] = [UploadedFile::fake()->create('bad.txt', 1, 'text/plain')];
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->assertSame('Product being reviewed', $product->refresh()->name);
        $this->assertNull($product->image_path);
    }

    public function test_bulk_save_removes_new_images_if_the_database_save_fails(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create($this->productData());
        Event::listen('eloquent.saving: '.Product::class, function (): void {
            throw new \RuntimeException('Database save failed.');
        });

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->postJson(route('admin.products.incomplete.bulk.update', [$product->category_id, $product]), [
                'version' => $product->bulkEditVersion(),
                'name' => 'Changed product',
                'category_id' => $product->category_id,
                'image_count' => 1,
                'images' => [UploadedFile::fake()->image('new.jpg')],
            ])->assertInternalServerError();

        $this->assertSame([], $disk->allFiles('products'));
        $this->assertSame('Product being reviewed', $product->refresh()->name);
        $this->assertNull($product->image_path);
    }

    public function test_bulk_save_rejects_out_of_category_and_stale_products(): void
    {
        $product = Product::query()->create($this->productData());
        $otherCategory = Category::query()->create(['name' => 'Other category', 'slug' => 'other-category']);
        $data = [
            'version' => $product->bulkEditVersion(),
            'name' => 'Changed product',
            'category_id' => $product->category_id,
            'image_count' => 0,
        ];
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->postJson(route('admin.products.incomplete.bulk.update', [$otherCategory, $product]), $data)
            ->assertConflict();

        $product->update(['description' => 'Changed elsewhere']);
        $this->postJson(route('admin.products.incomplete.bulk.update', [$product->category_id, $product]), $data)
            ->assertConflict()
            ->assertJsonPath('message', 'This product was changed elsewhere. Reload the page before editing it again.');
        $this->assertSame('Product being reviewed', $product->refresh()->name);
        $this->assertSame('Changed elsewhere', $product->description);
    }

    public function test_editing_product_content_updates_the_report_and_cleans_up_gallery_files(): void
    {
        $disk = Storage::fake('public');
        $product = Product::query()->create($this->productData() + ['image_url' => 'https://example.com/main.jpg']);
        $report = route('admin.products.incomplete');
        $edit = route('admin.products.update', $product);
        $productData = $product->only('name', 'price', 'category_id', 'stock_quantity', 'is_active') + [
            'specifications' => str_repeat('Connections ', 150),
            'description' => str_repeat('Performance ', 280),
        ];

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get($report)
            ->assertOk()
            ->assertSee($product->name)
            ->assertSee('0 words · Needs review')
            ->assertSee('1 image · Needs review');

        $this->put($edit, $productData + ['gallery_images' => [
            UploadedFile::fake()->image('front.jpg'),
            UploadedFile::fake()->image('back.jpg'),
            UploadedFile::fake()->image('side.jpg'),
        ]])->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $oldPaths = $product->gallery_image_paths;
        $this->assertCount(3, $oldPaths);
        $disk->assertExists($oldPaths);
        $this->get($report)->assertOk()->assertDontSee(route('admin.products.edit', $product));
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee($oldPaths[0]);

        $this->from(route('admin.products.edit', $product))
            ->put($edit, $productData + ['gallery_images' => [UploadedFile::fake()->image('extra.jpg')]])
            ->assertSessionHasErrors('gallery_images');
        $this->assertSame($oldPaths, $product->refresh()->gallery_image_paths);

        $this->put($edit, $productData + ['remove_gallery_images' => array_slice($oldPaths, 0, 2)])
            ->assertRedirect(route('admin.products.index'));

        $this->assertSame([$oldPaths[2]], $product->refresh()->gallery_image_paths);
        $disk->assertMissing(array_slice($oldPaths, 0, 2));
        $this->get($report)->assertOk()->assertSee($product->name)->assertSee('2 images · Needs review');

        $this->delete(route('admin.products.destroy', $product))->assertRedirect(route('admin.products.index'));
        $disk->assertExists($oldPaths[2]);
    }

    public function test_admin_can_upload_four_product_images_from_one_selection(): void
    {
        Storage::fake('public');
        $product = Product::query()->create($this->productData());
        $edit = route('admin.products.update', $product);
        $productData = $product->only('name', 'price', 'category_id', 'stock_quantity', 'is_active');

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put($edit, $productData + [
                'product_images' => [
                    UploadedFile::fake()->image('main.jpg'),
                    UploadedFile::fake()->image('angle-two.jpg', 4001, 3000)->size(20 * 1024),
                    UploadedFile::fake()->image('angle-three.jpg'),
                    UploadedFile::fake()->image('angle-four.jpg'),
                ],
            ])
            ->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertNotNull($product->image_path);
        $this->assertCount(3, $product->gallery_image_paths);
    }

    public function test_product_image_upload_rejects_files_over_twenty_megabytes(): void
    {
        $product = Product::query()->create($this->productData());
        $productData = $product->only('name', 'price', 'category_id', 'stock_quantity', 'is_active');

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->from(route('admin.products.edit', $product))
            ->put(route('admin.products.update', $product), $productData + [
                'product_images' => [
                    UploadedFile::fake()->image('too-large.jpg')->size((20 * 1024) + 1),
                ],
            ])
            ->assertRedirect(route('admin.products.edit', $product))
            ->assertSessionHasErrors('product_images.0');
    }

    public function test_admin_can_delete_a_product_from_the_incomplete_report(): void
    {
        $product = Product::query()->create($this->productData());
        $report = route('admin.products.incomplete', ['search' => 'being reviewed']);
        $delete = route('admin.products.destroy', $product);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get($report)
            ->assertOk()
            ->assertSee('action="'.$delete.'"', false)
            ->assertSee('Delete '.$product->name);

        $this->delete($delete, ['return_to' => 'incomplete', 'search' => 'being reviewed'])
            ->assertRedirect($report)
            ->assertSessionHas('success', $product->name.' was moved to the archive.');

        $this->assertSoftDeleted($product);
        $this->get($report)->assertOk()->assertDontSee($delete);
    }

    public function test_deleting_an_incomplete_product_preserves_the_category_filter(): void
    {
        $product = Product::query()->create($this->productData());
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->delete(route('admin.products.destroy', $product), [
                'return_to' => 'incomplete',
                'category_id' => $product->category_id,
                'search' => 'reviewed',
            ])->assertRedirect(route('admin.products.incomplete', ['search' => 'reviewed', 'category_id' => $product->category_id]));
    }

    public function test_deleting_all_incomplete_products_requires_admin_access(): void
    {
        $product = Product::query()->create($this->productData());
        $url = route('admin.products.destroy-incomplete');

        $this->delete($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->delete($url)->assertForbidden();

        $this->assertModelExists($product);
    }

    public function test_admin_can_delete_all_incomplete_products_without_deleting_complete_products_or_shared_images(): void
    {
        $disk = Storage::fake('public');
        $incomplete = Product::query()->create($this->productData() + [
            'image_path' => 'products/shared.jpg',
            'gallery_image_paths' => ['products/incomplete.jpg'],
        ]);
        $categoryId = $incomplete->category_id;
        $complete = Product::query()->create([
            'category_id' => $categoryId,
            'name' => 'Complete product',
            'price' => 100,
            'stock_quantity' => 1,
            'specifications' => str_repeat('USB-C ', 150),
            'description' => str_repeat('Reliable ', 280),
            'image_path' => 'products/shared.jpg',
            'gallery_image_paths' => ['products/second.jpg', 'products/third.jpg'],
        ]);
        foreach (['products/shared.jpg', 'products/incomplete.jpg', 'products/second.jpg', 'products/third.jpg'] as $path) {
            $disk->put($path, 'image');
        }
        foreach (range(1, 13) as $number) {
            Product::query()->create([
                'category_id' => $categoryId,
                'name' => "Other incomplete product {$number}",
                'price' => 100,
                'stock_quantity' => 1,
                'is_active' => false,
            ]);
        }

        $url = route('admin.products.destroy-incomplete');
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('admin.products.incomplete', ['search' => 'being reviewed']))
            ->assertOk()
            ->assertSee('action="'.$url.'"', false)
            ->assertSee('Delete all incomplete products')
            ->assertSee('outside the current search and page');

        $this->delete($url)
            ->assertRedirect(route('admin.products.incomplete'))
            ->assertSessionHas('success', '14 incomplete products were moved to the archive.');

        $this->assertSoftDeleted($incomplete);
        $this->assertNotSoftDeleted($complete);
        $this->assertSame(1, Product::query()->count());
        $disk->assertExists(['products/shared.jpg', 'products/incomplete.jpg', 'products/second.jpg', 'products/third.jpg']);
    }

    private function productData(): array
    {
        $category = Category::query()->create(['name' => 'Audit category', 'slug' => 'audit-category']);

        return [
            'category_id' => $category->id,
            'name' => 'Product being reviewed',
            'price' => 100,
            'stock_quantity' => 1,
            'is_active' => true,
        ];
    }
}

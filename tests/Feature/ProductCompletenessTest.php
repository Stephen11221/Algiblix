<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProductCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_incomplete_product_report_requires_admin_access(): void
    {
        $url = route('admin.products.incomplete');

        $this->get($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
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
            $response->assertDontSee($product->name)->assertSee('All products meet the content requirements.');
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
        $disk->assertMissing($oldPaths[2]);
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
            ->assertSessionHas('success', $product->name.' was deleted.');

        $this->assertModelMissing($product);
        $this->get($report)->assertOk()->assertDontSee($delete);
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
            ->assertSessionHas('success', '14 incomplete products were deleted.');

        $this->assertModelMissing($incomplete);
        $this->assertModelExists($complete);
        $this->assertDatabaseCount('products', 1);
        $disk->assertMissing('products/incomplete.jpg');
        $disk->assertExists(['products/shared.jpg', 'products/second.jpg', 'products/third.jpg']);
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

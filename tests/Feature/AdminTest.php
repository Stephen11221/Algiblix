<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StorefrontSeeder::class);
    }

    public function test_store_branding_requires_an_admin(): void
    {
        $this->get(route('admin.branding.edit'))->assertRedirect(route('admin.login'));
        $this->put(route('admin.branding.update'), ['store_name' => 'New Store'])->assertRedirect(route('admin.login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.branding.edit'))->assertForbidden();
        $this->put(route('admin.branding.update'), ['store_name' => 'New Store'])->assertForbidden();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_can_update_and_remove_store_branding(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.branding.edit'))->assertOk()->assertSee('Store name')->assertSee('Store logo');

        $this->put(route('admin.branding.update'), [
            'store_name' => 'New & Co',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');

        $logo = DB::table('settings')->where('key', 'store_logo_path')->value('value');
        Storage::disk('public')->assertExists($logo);
        $this->assertDatabaseHas('settings', ['key' => 'store_name', 'value' => 'New & Co']);
        $this->get(route('home'))->assertOk()
            ->assertSee('New &amp; Co | Tech and office supplies', false)
            ->assertSee(Storage::disk('public')->url($logo), false)
            ->assertSee('data-store-name="New &amp; Co"', false);

        $this->put(route('admin.branding.update'), ['store_name' => 'Renamed'])
            ->assertRedirect(route('admin.branding.edit'));
        Storage::disk('public')->assertExists($logo);

        $this->put(route('admin.branding.update'), [
            'store_name' => 'Renamed',
            'logo' => UploadedFile::fake()->image('new-logo.png'),
        ])->assertRedirect(route('admin.branding.edit'));
        $newLogo = DB::table('settings')->where('key', 'store_logo_path')->value('value');
        Storage::disk('public')->assertMissing($logo);
        Storage::disk('public')->assertExists($newLogo);

        $this->put(route('admin.branding.update'), ['store_name' => 'Renamed', 'remove_logo' => '1'])
            ->assertRedirect(route('admin.branding.edit'));
        Storage::disk('public')->assertMissing($newLogo);
        $this->get(route('home'))->assertSee('Renamed')->assertDontSee(Storage::disk('public')->url($newLogo), false);
    }

    public function test_store_branding_rejects_invalid_name_and_logo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.branding.edit'))
            ->put(route('admin.branding.update'), [
                'store_name' => str_repeat('a', 81),
                'logo' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
            ])->assertSessionHasErrors(['store_name', 'logo']);

        $this->assertDatabaseCount('settings', 0);
        Storage::disk('public')->assertDirectoryEmpty('branding');
    }

    public function test_admin_can_upload_replace_and_remove_store_favicon(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());
        $this->get(route('home'))->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false);
        $this->get(route('admin.branding.edit'))->assertSee('Store favicon');

        $this->put(route('admin.branding.update'), [
            'store_name' => 'Store',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'favicon' => UploadedFile::fake()->image('icon.png', 32, 32),
        ])->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');

        $favicon = DB::table('settings')->where('key', 'store_favicon_path')->value('value');
        $logo = DB::table('settings')->where('key', 'store_logo_path')->value('value');
        Storage::disk('public')->assertExists($favicon);
        $this->get(route('home'))->assertSee('<link rel="icon" href="'.Storage::disk('public')->url($favicon).'">', false);
        $this->get(route('catalog'))->assertSee(Storage::disk('public')->url($favicon), false);
        $this->get(route('admin.branding.edit'))->assertSee('Remove current favicon');

        $this->put(route('admin.branding.update'), ['store_name' => 'Store'])
            ->assertRedirect(route('admin.branding.edit'));
        Storage::disk('public')->assertExists($favicon);
        $this->assertDatabaseHas('settings', ['key' => 'store_favicon_path', 'value' => $favicon]);

        $png = UploadedFile::fake()->image('icon.png', 16, 16)->getContent();
        $ico = pack('vvv', 0, 1, 1).pack('CCCCvvVV', 16, 16, 0, 0, 1, 32, strlen($png), 22).$png;
        $this->put(route('admin.branding.update'), [
            'store_name' => 'Store',
            'favicon' => UploadedFile::fake()->createWithContent('icon.ico', $ico),
            'remove_favicon' => '1',
        ])->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');

        $newFavicon = DB::table('settings')->where('key', 'store_favicon_path')->value('value');
        $this->assertNotSame($favicon, $newFavicon);
        Storage::disk('public')->assertMissing($favicon);
        Storage::disk('public')->assertExists($newFavicon);
        $this->get(route('home'))->assertSee(Storage::disk('public')->url($newFavicon), false);

        $this->put(route('admin.branding.update'), ['store_name' => 'Store', 'remove_favicon' => '1'])
            ->assertRedirect(route('admin.branding.edit'));
        Storage::disk('public')->assertMissing($newFavicon);
        Storage::disk('public')->assertExists($logo);
        $this->get(route('home'))->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false);
    }

    public function test_store_branding_rejects_invalid_favicons_without_changing_existing_branding(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());
        $this->put(route('admin.branding.update'), [
            'store_name' => 'Store',
            'favicon' => UploadedFile::fake()->image('valid.png', 32, 32),
        ])->assertSessionHas('success');
        $favicon = DB::table('settings')->where('key', 'store_favicon_path')->value('value');

        foreach ([
            UploadedFile::fake()->create('icon.svg', 1, 'image/svg+xml'),
            UploadedFile::fake()->image('icon.jpg', 32, 32),
            UploadedFile::fake()->image('large.png', 1025, 32),
            UploadedFile::fake()->image('heavy.png', 32, 32)->size(1025),
        ] as $invalidFavicon) {
            $this->from(route('admin.branding.edit'))->put(route('admin.branding.update'), [
                'store_name' => 'Changed',
                'favicon' => $invalidFavicon,
            ])->assertSessionHasErrors('favicon');
        }

        $this->assertDatabaseHas('settings', ['key' => 'store_name', 'value' => 'Store']);
        $this->assertDatabaseHas('settings', ['key' => 'store_favicon_path', 'value' => $favicon]);
        Storage::disk('public')->assertExists($favicon);
    }

    public function test_failed_favicon_upload_cleans_up_new_logo_without_saving_changes(): void
    {
        $disk = Storage::fake('public');
        $mock = \Mockery::mock($disk)->makePartial();
        $calls = 0;
        $mock->shouldReceive('putFileAs')->twice()->andReturnUsing(
            function ($path, $file, $name, $options) use ($disk, &$calls) {
                return ++$calls === 1 ? $disk->putFileAs($path, $file, $name, $options) : false;
            },
        );
        Storage::set('public', $mock);

        $this->actingAs($this->makeAdmin())->put(route('admin.branding.update'), [
            'store_name' => 'Store',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'favicon' => UploadedFile::fake()->image('icon.png', 32, 32),
        ])->assertInternalServerError();

        $disk->assertDirectoryEmpty('branding');
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_can_save_branding_without_a_name_when_a_logo_is_present(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->put(route('admin.branding.update'), [
            'store_name' => '',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');

        $logo = DB::table('settings')->where('key', 'store_logo_path')->value('value');
        $this->assertDatabaseHas('settings', ['key' => 'store_name', 'value' => '']);
        Storage::disk('public')->assertExists($logo);
        $this->get(route('home'))->assertOk()
            ->assertSee(Storage::disk('public')->url($logo), false)
            ->assertSee('aria-label="Store home"', false)
            ->assertSee('<title>Tech and office supplies in Nairobi</title>', false)
            ->assertSee('data-store-name=""', false)
            ->assertDontSee('class="brand__dot"', false)
            ->assertDontSee('trading as');
        $this->get(route('catalog'))->assertSee('<title>Catalog</title>', false);

        $this->put(route('admin.branding.update'), ['store_name' => ''])
            ->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');
        Storage::disk('public')->assertExists($logo);
    }

    public function test_store_name_is_required_without_a_logo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->from(route('admin.branding.edit'))
            ->put(route('admin.branding.update'), ['store_name' => ''])
            ->assertSessionHasErrors('store_name');

        $this->put(route('admin.branding.update'), [
            'store_name' => 'Store',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect(route('admin.branding.edit'));
        $logo = DB::table('settings')->where('key', 'store_logo_path')->value('value');

        $this->from(route('admin.branding.edit'))
            ->put(route('admin.branding.update'), ['store_name' => '', 'remove_logo' => '1'])
            ->assertSessionHasErrors('store_name');
        Storage::disk('public')->assertExists($logo);
        $this->assertDatabaseHas('settings', ['key' => 'store_name', 'value' => 'Store']);

        $this->put(route('admin.branding.update'), [
            'store_name' => '',
            'remove_logo' => '1',
            'logo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertRedirect(route('admin.branding.edit'))->assertSessionHas('success');
        Storage::disk('public')->assertMissing($logo);
    }

    public function test_admin_can_adjust_logo_size_and_keep_it_when_omitted(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->put(route('admin.branding.update'), [
            'store_name' => 'New Store',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'logo_size' => 50,
        ])->assertRedirect(route('admin.branding.edit'));
        $this->assertDatabaseHas('settings', ['key' => 'store_logo_size', 'value' => '50']);
        $this->get(route('home'))->assertSee('style="--logo-scale: 0.5"', false);

        $this->put(route('admin.branding.update'), ['store_name' => 'New Store', 'logo_size' => 200])
            ->assertRedirect(route('admin.branding.edit'));
        $this->assertDatabaseHas('settings', ['key' => 'store_logo_size', 'value' => '200']);
        $this->get(route('admin.branding.edit'))->assertSee('value="200"', false);
        $this->get(route('catalog'))->assertSee('style="--logo-scale: 2"', false);

        $this->put(route('admin.branding.update'), ['store_name' => 'New Store'])
            ->assertRedirect(route('admin.branding.edit'));
        $this->assertDatabaseHas('settings', ['key' => 'store_logo_size', 'value' => '200']);
    }

    public function test_store_branding_rejects_invalid_logo_sizes(): void
    {
        $this->actingAs($this->makeAdmin());

        foreach ([49, 201, '1.5', ''] as $size) {
            $this->from(route('admin.branding.edit'))
                ->put(route('admin.branding.update'), ['store_name' => 'New Store', 'logo_size' => $size])
                ->assertSessionHasErrors('logo_size');
        }

        $this->assertDatabaseMissing('settings', ['key' => 'store_logo_size']);
    }

    public function test_admin_pages_require_an_admin_account(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get(route('admin.slides.index'))->assertRedirect(route('admin.login'));
        $this->delete(route('admin.products.destroy-all'))->assertRedirect(route('admin.login'));
        $this->delete(route('admin.categories.destroy-empty'))->assertRedirect(route('admin.login'));

        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertForbidden();

        $this->delete(route('admin.products.destroy-all'))->assertForbidden();
        $this->delete(route('admin.categories.destroy-empty'))->assertForbidden();
    }

    public function test_admin_can_change_visibility_of_all_unarchived_products_in_a_category(): void
    {
        $category = Category::query()->create(['name' => 'Bulk visibility', 'slug' => 'bulk-visibility', 'is_active' => true]);
        $otherCategory = Category::query()->create(['name' => 'Other visibility', 'slug' => 'other-visibility']);
        $products = collect(range(1, 13))->map(fn (int $number) => Product::query()->create([
            'name' => "Visibility product {$number}",
            'category_id' => $category->id,
            'price' => 100,
            'stock_quantity' => 1,
            'is_active' => $number % 2 === 0,
        ]));
        $archived = Product::query()->create(['name' => 'Archived visibility', 'category_id' => $category->id, 'price' => 100, 'stock_quantity' => 1, 'is_active' => true]);
        $archived->delete();
        $other = Product::query()->create(['name' => 'Other visibility product', 'category_id' => $otherCategory->id, 'price' => 100, 'stock_quantity' => 1, 'is_active' => true]);
        $url = route('admin.products.category-visibility.update');

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.index', ['search' => 'no matching products']))
            ->assertOk()
            ->assertSee('Category for bulk visibility')
            ->assertSee('Bulk visibility')
            ->assertSee('outside the current search and page');

        $this->patch($url, ['category_id' => $category->id, 'is_active' => '0'])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success');

        foreach ($products as $product) {
            $this->assertFalse($product->fresh()->is_active);
        }
        $this->assertTrue($other->fresh()->is_active);
        $this->assertTrue($archived->fresh()->is_active);
        $this->get(route('products.show', $products->first()))->assertNotFound();

        $this->patch($url, ['category_id' => $category->id, 'is_active' => '1'])
            ->assertRedirect(route('admin.products.index'));

        foreach ($products as $product) {
            $this->assertTrue($product->fresh()->is_active);
        }
        $this->assertTrue($category->fresh()->is_active);
        $this->get(route('products.show', $products->first()))->assertOk();
    }

    public function test_category_visibility_requires_admin_and_valid_input(): void
    {
        $product = Product::query()->firstOrFail();
        $url = route('admin.products.category-visibility.update');
        $data = ['category_id' => $product->category_id, 'is_active' => '0'];
        $this->patch($url, $data)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->patch($url, $data)->assertForbidden();
        $this->actingAs($this->makeAdmin());
        $this->from(route('admin.products.index'))->patch($url, ['category_id' => '', 'is_active' => '0'])
            ->assertSessionHasErrors('category_id');
        $this->patch($url, ['category_id' => 999999, 'is_active' => '0'])
            ->assertSessionHasErrors('category_id');
        $this->patch($url, ['category_id' => $product->category_id, 'is_active' => 'invalid'])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_categories_without_images_report_requires_admin_access(): void
    {
        $url = route('admin.categories.without-images');

        $this->get($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_duplicate_category_review_requires_admin_access(): void
    {
        $url = route('admin.categories.duplicates', ['results' => 1]);

        $this->get($url)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_duplicate_category_review_finds_similar_names_without_changing_categories(): void
    {
        $accessories = Category::query()->create(['name' => 'Accessories', 'slug' => 'accessories', 'image_url' => 'https://example.com/image.jpg']);
        $computers = Category::query()->create(['name' => 'Computer Accessoriis', 'slug' => 'computer-accessoriis']);
        $storage = Category::query()->create(['name' => 'Storage', 'slug' => 'storage']);
        $storageLower = Category::query()->create(['name' => 'storage', 'slug' => 'storage-lower']);
        $unrelated = Category::query()->create(['name' => 'Garden Tools', 'slug' => 'garden-tools']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee(route('admin.categories.duplicates'));

        $this->get(route('admin.categories.duplicates'))
            ->assertOk()
            ->assertSee('No categories are merged automatically.')
            ->assertSee('Refresh results')
            ->assertDontSee('data-refresh-url', false)
            ->assertSee('Computer Accessoriis')
            ->assertSee('Accessories')
            ->assertSee('Storage')
            ->assertSee('storage')
            ->assertSee('Has image')
            ->assertSee('Suggested to keep')
            ->assertSee(route('admin.categories.edit', $accessories))
            ->assertDontSee('Garden Tools');

        $this->get(route('admin.categories.duplicates', ['results' => 1]))
            ->assertOk()
            ->assertSee('Computer Accessoriis')
            ->assertDontSee('<!DOCTYPE html>', false);

        $computers->update(['name' => 'Desktop hardware']);
        $this->get(route('admin.categories.duplicates', ['results' => 1]))
            ->assertOk()
            ->assertDontSee('Computer Accessoriis')
            ->assertDontSee('Desktop hardware');

        foreach ([$accessories, $computers, $storage, $storageLower, $unrelated] as $category) {
            $this->assertModelExists($category);
        }
    }

    public function test_category_merge_requires_admin_access(): void
    {
        $first = Category::query()->where('name', 'Laptops')->firstOrFail();
        $second = Category::query()->where('name', 'Computers')->firstOrFail();
        $confirmation = route('admin.categories.merge.confirm', ['first' => $first, 'second' => $second]);
        $data = ['first_id' => $first->id, 'second_id' => $second->id, 'keep_id' => $first->id];

        $this->get($confirmation)->assertRedirect(route('admin.login'));
        $this->post(route('admin.categories.merge'), $data)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get($confirmation)->assertForbidden();
        $this->post(route('admin.categories.merge'), $data)->assertForbidden();

        $this->assertModelExists($first);
        $this->assertModelExists($second);
    }

    public function test_admin_can_choose_category_to_keep_and_merge_products(): void
    {
        $disk = Storage::fake('public');
        $first = Category::query()->create(['name' => 'Storage Devices', 'slug' => 'storage-devices', 'image_path' => 'categories/storage.jpg']);
        $second = Category::query()->create(['name' => 'Storage', 'slug' => 'storage']);
        $disk->put('categories/storage.jpg', 'image');
        $product = Product::query()->create(['name' => 'Merge Drive', 'category_id' => $first->id, 'price' => 100, 'stock_quantity' => 1]);
        $keepProduct = Product::query()->create(['name' => 'Existing Drive', 'category_id' => $second->id, 'price' => 100, 'stock_quantity' => 1]);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.duplicates'))
            ->assertOk()
            ->assertSee(route('admin.categories.merge.confirm', ['first' => $second, 'second' => $first]));

        $confirmation = route('admin.categories.merge.confirm', ['first' => $first, 'second' => $second]);
        $this->get($confirmation)
            ->assertOk()
            ->assertSee('value="'.$first->id.'" checked', false)
            ->assertSee('The other category and its details will be deleted')
            ->assertSee('Confirm merge');

        $this->post(route('admin.categories.merge'), [
            'first_id' => $first->id,
            'second_id' => $second->id,
            'keep_id' => $second->id,
        ])->assertRedirect(route('admin.categories.duplicates'))
            ->assertSessionHas('success', 'Storage Devices was merged into Storage. Uploaded image files were retained.');

        $this->assertModelMissing($first);
        $this->assertModelExists($second);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'category_id' => $second->id]);
        $this->assertDatabaseHas('products', ['id' => $keepProduct->id, 'category_id' => $second->id]);
        $disk->assertExists('categories/storage.jpg');
    }

    public function test_category_merge_rejects_invalid_or_stale_category_choices(): void
    {
        $first = Category::query()->where('name', 'Laptops')->firstOrFail();
        $second = Category::query()->where('name', 'Computers')->firstOrFail();
        $other = Category::query()->where('name', 'Peripherals')->firstOrFail();
        $url = route('admin.categories.merge');
        $this->actingAs($this->makeAdmin());

        $this->from(route('admin.categories.duplicates'))->post($url, [
            'first_id' => $first->id, 'second_id' => $first->id, 'keep_id' => $first->id,
        ])->assertSessionHasErrors('second_id');
        $this->from(route('admin.categories.duplicates'))->post($url, [
            'first_id' => $second->id, 'second_id' => (string) $second->id, 'keep_id' => $second->id,
        ])->assertSessionHasErrors('second_id');
        $this->from(route('admin.categories.duplicates'))->post($url, [
            'first_id' => $first->id, 'second_id' => $second->id, 'keep_id' => $other->id,
        ])->assertSessionHasErrors('keep_id');
        $this->from(route('admin.categories.duplicates'))->post($url, [
            'first_id' => [$first->id], 'second_id' => $second->id, 'keep_id' => $second->id,
        ])->assertSessionHasErrors('first_id');
        $this->post($url, [
            'first_id' => $first->id, 'second_id' => 999999, 'keep_id' => $first->id,
        ])->assertRedirect(route('admin.categories.duplicates'))
            ->assertSessionHas('error', 'One of the categories no longer exists. No categories were merged.');

        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $this->assertModelExists($other);
    }

    public function test_category_merge_keeps_selected_image_and_requires_a_choice_for_ties(): void
    {
        $withImage = Category::query()->create(['name' => 'Storage Devices', 'slug' => 'storage-devices', 'image_url' => 'https://example.com/image.jpg']);
        $withoutImage = Category::query()->create(['name' => 'Storage', 'slug' => 'storage']);
        $product = Product::query()->create(['name' => 'External Drive', 'category_id' => $withoutImage->id, 'price' => 100, 'stock_quantity' => 1]);
        $equalFirst = Category::query()->create(['name' => 'Screen', 'slug' => 'screen']);
        $equalSecond = Category::query()->create(['name' => 'Screens', 'slug' => 'screens']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.merge.confirm', ['first' => $equalFirst, 'second' => $equalSecond]))
            ->assertOk()
            ->assertDontSee('value="'.$equalFirst->id.'" checked', false)
            ->assertDontSee('value="'.$equalSecond->id.'" checked', false);

        $this->post(route('admin.categories.merge'), [
            'first_id' => $withImage->id, 'second_id' => $withoutImage->id, 'keep_id' => $withImage->id,
        ])->assertRedirect(route('admin.categories.duplicates'));

        $this->assertDatabaseHas('categories', ['id' => $withImage->id, 'image_url' => 'https://example.com/image.jpg']);
        $this->assertModelMissing($withoutImage);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'category_id' => $withImage->id]);
    }

    public function test_admin_can_find_and_edit_categories_without_images(): void
    {
        $missing = Category::query()->create(['name' => 'No Image Category', 'slug' => 'no-image-category', 'is_active' => false]);
        $empty = Category::query()->create(['name' => 'Empty Image Category', 'slug' => 'empty-image-category', 'image_path' => '', 'image_url' => '']);
        Category::query()->create(['name' => 'Uploaded Image Category', 'slug' => 'uploaded-image-category', 'image_path' => 'categories/image.jpg']);
        Category::query()->create(['name' => 'URL Image Category', 'slug' => 'url-image-category', 'image_url' => 'https://example.com/image.jpg']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee(route('admin.categories.without-images'));

        $this->get(route('admin.categories.without-images'))
            ->assertOk()
            ->assertSee($missing->name)
            ->assertSee($empty->name)
            ->assertSee(route('admin.categories.edit', $missing))
            ->assertSee('Hidden')
            ->assertDontSee('Uploaded Image Category')
            ->assertDontSee('URL Image Category');

        $missing->update(['image_url' => 'https://example.com/new.jpg']);
        $empty->update(['image_path' => 'categories/new.jpg']);

        $this->get(route('admin.categories.without-images'))
            ->assertOk()
            ->assertDontSee($missing->name)
            ->assertSee('All categories have images.');
    }

    public function test_categories_without_images_report_paginates(): void
    {
        foreach (range(1, 13) as $number) {
            Category::query()->create([
                'name' => sprintf('Image missing %02d', $number),
                'slug' => "image-missing-{$number}",
            ]);
        }

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.without-images'))
            ->assertOk()
            ->assertSee('Image missing 01')
            ->assertDontSee('Image missing 13');

        $this->get(route('admin.categories.without-images', ['page' => 2]))
            ->assertOk()
            ->assertSee('Image missing 13')
            ->assertDontSee('Image missing 01');
    }

    public function test_admin_can_sign_in_and_sign_out(): void
    {
        $admin = $this->makeAdmin(['email' => 'admin@example.com', 'password' => 'secure-password']);

        $this->get(route('admin.login'))->assertOk()
            ->assertSee('name="password" type="password"', false)
            ->assertSee('aria-label="Show password" aria-controls="password"', false);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'secure-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Recently added');

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_account_settings_require_an_admin(): void
    {
        $this->get('/admin/account')->assertRedirect(route('admin.login'));
        $this->put('/admin/account')->assertRedirect(route('admin.login'));

        $this->actingAs(User::factory()->create())
            ->get('/admin/account')->assertForbidden();
        $this->put('/admin/account')->assertForbidden();
    }

    public function test_admin_can_update_their_account_and_sign_in_with_new_credentials(): void
    {
        $admin = $this->makeAdmin(['name' => 'Original', 'email' => 'old@example.com', 'password' => 'old-password-123']);
        $other = $this->makeAdmin(['name' => 'Other Admin']);

        $this->actingAs($admin)->get('/admin/account')->assertOk()
            ->assertSee('Original')
            ->assertSee('old@example.com');

        $this->put('/admin/account', [
            'name' => 'Updated Admin',
            'email' => 'NEW@example.com',
            'current_password' => 'old-password-123',
            'password' => '',
            'is_admin' => false,
            'id' => $other->id,
        ])->assertRedirect('/admin/account')->assertSessionHas('success');

        $admin->refresh();
        $this->assertSame('Updated Admin', $admin->name);
        $this->assertSame('new@example.com', $admin->email);
        $this->assertNull($admin->email_verified_at);
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('old-password-123', $admin->password));
        $this->assertSame('Other Admin', $other->refresh()->name);

        $this->put('/admin/account', [
            'name' => 'Updated Admin',
            'email' => 'new@example.com',
            'current_password' => 'old-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/admin/account')->assertSessionHas('success');
        $this->assertTrue(Hash::check('new-password-123', $admin->refresh()->password));
        $this->get('/admin/account')->assertOk();

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), ['email' => 'new@example.com', 'password' => 'old-password-123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('admin.login.store'), ['email' => 'new@example.com', 'password' => 'new-password-123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_account_updates_reject_invalid_details_without_changing_the_account(): void
    {
        $admin = $this->makeAdmin(['name' => 'Original', 'email' => 'old@example.com', 'password' => 'old-password-123']);
        User::factory()->create(['email' => 'taken@example.com']);
        $this->actingAs($admin);

        $this->from('/admin/account')->put('/admin/account', [
            'name' => 'Changed',
            'email' => 'taken@example.com',
            'current_password' => 'incorrect',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['email', 'current_password', 'password']);

        $this->from('/admin/account')->put('/admin/account', [
            'name' => 'Changed',
            'email' => 'new@example.com',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors(['current_password', 'password']);

        $this->from('/admin/account')->put('/admin/account', [
            'name' => 'Changed',
            'email' => 'new@example.com',
            'current_password' => 'old-password-123',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->from('/admin/account')->put('/admin/account', [
            'name' => 'Changed',
            'email' => 'new@example.com',
            'current_password' => 'old-password-123',
            'password' => 'new-password-123',
            'password_confirmation' => 'different-password',
        ])->assertSessionHasErrors('password');

        $this->from('/admin/account')->put('/admin/account', [
            'name' => '',
            'email' => 'not-an-email',
            'current_password' => 'old-password-123',
        ])->assertSessionHasErrors(['name', 'email']);

        $admin->refresh();
        $this->assertSame('Original', $admin->name);
        $this->assertSame('old@example.com', $admin->email);
        $this->assertTrue(Hash::check('old-password-123', $admin->password));
    }

    public function test_account_updates_limit_password_verification_attempts(): void
    {
        $admin = $this->makeAdmin(['password' => 'old-password-123']);
        $this->actingAs($admin);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->put('/admin/account', [
                'name' => $admin->name,
                'email' => $admin->email,
                'current_password' => 'incorrect',
            ])->assertSessionHasErrors('current_password');
        }

        $this->put('/admin/account', [
            'name' => $admin->name,
            'email' => $admin->email,
            'current_password' => 'old-password-123',
        ])->assertTooManyRequests();
    }

    public function test_non_admin_users_cannot_sign_in_to_admin(): void
    {
        $user = User::factory()->create(['password' => 'secure-password']);

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), [
                'email' => $user->email,
                'password' => 'secure-password',
            ])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_can_create_update_and_delete_products(): void
    {
        $admin = $this->makeAdmin();
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('HP EliteBook 840 G11');

        $this->post(route('admin.products.store'), [
            'category_id' => $category->id,
            'name' => 'Admin-created laptop',
            'description' => 'Created in the admin panel.',
            'price' => 45000,
            'compare_at_price' => 50000,
            'stock_quantity' => 7,
            'is_featured' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('name', 'Admin-created laptop')->firstOrFail();
        $this->assertTrue($product->is_featured);
        $this->assertSame(7, $product->stock_quantity);

        $this->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => 'Updated laptop name',
            'price' => 43000,
            'stock_quantity' => 5,
            'is_active' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Updated laptop name', 'price' => 43000]);

        $this->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertSoftDeleted($product);
    }

    public function test_product_edit_page_links_to_pinterest_search_above_the_name_field(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->update(['name' => 'HP & <Pro> + Test']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSeeInOrder([
                'https://www.pinterest.com/search/pins/?q=HP%20%26%20%3CPro%3E%20%2B%20Test',
                'Find images on Pinterest',
                'Product name',
            ], false)
            ->assertDontSee('HP & <Pro> + Test', false);

        $this->get(route('admin.products.create'))
            ->assertOk()
            ->assertDontSee('Find images on Pinterest');
    }

    public function test_product_edit_page_links_to_a_single_chatgpt_prompt_for_four_images(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->update(['name' => 'HP & <Pro> + Test']);

        $response = $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSeeInOrder([
                'https://chatgpt.com/?q=Find%204%20product%20images%20for%3A%20HP%20%26%20%3CPro%3E%20%2B%20Test',
                'Search with ChatGPT',
                'Product name',
            ], false)
            ->assertDontSee('HP & <Pro> + Test', false);

        $this->assertSame(1, substr_count($response->getContent(), 'https://chatgpt.com/?q='));

        $this->get(route('admin.products.create'))
            ->assertOk()
            ->assertDontSee('Search with ChatGPT');
    }

    public function test_updating_the_image_prompt_requires_admin_access(): void
    {
        $url = route('admin.products.image-prompt.update');
        $data = ['image_prompt' => 'Find images for {product_name}'];

        $this->put($url, $data)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->put($url, $data)->assertForbidden();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_can_save_a_shared_image_prompt_for_all_products(): void
    {
        $first = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $second = Product::query()->where('id', '!=', $first->id)->firstOrFail();
        $first->update(['name' => 'Mouse & One']);
        $second->update(['name' => 'Mouse Two']);
        $url = route('admin.products.image-prompt.update');

        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.edit', $first))
            ->put($url, ['image_prompt' => 'Find {product_name}'])
            ->assertRedirect(route('admin.products.edit', $first));

        $prompt = 'Create <script>alert(1)</script> for {product_name}';
        $this->from(route('admin.products.edit', $first))
            ->put($url, ['image_prompt' => $prompt])
            ->assertRedirect(route('admin.products.edit', $first))
            ->assertSessionHas('success', 'The image prompt was saved for all products.');

        $this->assertDatabaseCount('settings', 1);
        $this->assertDatabaseHas('settings', ['key' => 'product_image_prompt', 'value' => $prompt]);

        $this->get(route('admin.products.edit', $first))
            ->assertOk()
            ->assertSee('Create &lt;script&gt;alert(1)&lt;/script&gt; for {product_name}', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('https://chatgpt.com/?q=Create%20%3Cscript%3Ealert%281%29%3C%2Fscript%3E%20for%20Mouse%20%26%20One', false);

        $this->get(route('admin.products.edit', $second))
            ->assertOk()
            ->assertSee('https://chatgpt.com/?q=Create%20%3Cscript%3Ealert%281%29%3C%2Fscript%3E%20for%20Mouse%20Two', false);
    }

    public function test_image_prompt_requires_a_product_name_placeholder(): void
    {
        $product = Product::query()->firstOrFail();
        $url = route('admin.products.image-prompt.update');

        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.edit', $product))
            ->followingRedirects()
            ->put($url, ['image_prompt' => 'Find product images'])
            ->assertOk()
            ->assertSee('The prompt must contain {product_name}.');

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_image_prompt_rejects_empty_and_overlong_values(): void
    {
        $product = Product::query()->firstOrFail();
        $this->actingAs($this->makeAdmin());

        foreach (['', str_repeat('a', 4001).'{product_name}'] as $prompt) {
            $this->from(route('admin.products.edit', $product))
                ->put(route('admin.products.image-prompt.update'), ['image_prompt' => $prompt])
                ->assertSessionHasErrorsIn('imagePrompt', ['image_prompt']);
        }

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_can_delete_all_products_and_their_uploaded_images(): void
    {
        $disk = Storage::fake('public');

        $admin = $this->makeAdmin();
        $product = Product::query()->firstOrFail();
        $imagePath = 'products/catalogue-image.jpg';
        $galleryImagePath = 'products/catalogue-gallery-image.jpg';
        $disk->put($imagePath, 'image');
        $disk->put($galleryImagePath, 'gallery image');
        $product->update([
            'image_path' => $imagePath,
            'gallery_image_paths' => [$galleryImagePath],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Delete all products');

        $this->delete(route('admin.products.destroy-all'))
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'All products were moved to the archive.');

        $this->assertSame(0, Product::query()->count());
        $this->assertSoftDeleted($product);
        $disk->assertExists([$imagePath, $galleryImagePath]);

        $this->post(route('admin.products.archive.restore-all'))
            ->assertSessionHas('success', 'All archived products were restored.');

        $this->assertSame(0, Product::onlyTrashed()->count());
        $this->assertNotSoftDeleted($product);
    }

    public function test_admin_can_find_and_restore_an_archived_product(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->delete();
        $restore = route('admin.products.archive.restore', $product);

        $this->post($restore)->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->post($restore)->assertForbidden();
        $this->assertSoftDeleted($product);
        $this->get(route('products.show', $product))->assertNotFound();

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.archive', ['search' => 'EliteBook']))
            ->assertOk()
            ->assertSee('action="'.$restore.'"', false);

        $this->post($restore)->assertSessionHas('success', 'HP EliteBook 840 G11 was restored.');

        $this->assertNotSoftDeleted($product);
        $this->get(route('products.show', $product))->assertOk();
    }

    public function test_archived_products_keep_their_category_and_block_reimport(): void
    {
        $category = Category::query()->create(['name' => 'Old Stock', 'slug' => 'old-stock']);
        $product = Product::query()->create(['name' => 'Retired Drive', 'category_id' => $category->id, 'price' => 100, 'stock_quantity' => 1]);
        $product->delete();
        $this->actingAs($this->makeAdmin());

        $this->delete(route('admin.categories.destroy', $category))->assertSessionHas('error');
        $this->delete(route('admin.categories.destroy-empty'));
        $this->assertModelExists($category);

        $csv = "name,category,price,stock_quantity\nRetired Drive,Old Stock,200,2\n";
        $this->post(route('admin.products.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ])->assertSessionHasErrors('file');
        $this->post(route('admin.catalog-import.store'), [
            'catalog' => UploadedFile::fake()->createWithContent('catalog.csv', $csv),
        ])->assertSessionHasErrors('catalog');

        $this->assertSoftDeleted($product);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'price' => 100]);
    }

    public function test_admin_can_manage_categories_but_cannot_delete_a_category_with_products(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Test accessories',
                'description' => 'Useful extras',
                'sort_order' => 9,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $category = Category::query()->where('name', 'Test accessories')->firstOrFail();

        $this->put(route('admin.categories.update', $category), [
            'name' => 'Updated accessories',
            'description' => 'A better category',
            'sort_order' => 3,
        ])->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'slug' => 'updated-accessories']);

        $laptops = Category::query()->where('name', 'Laptops')->firstOrFail();
        $this->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $laptops))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories', ['id' => $laptops->id]);

        $this->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_admin_can_delete_empty_categories_in_bulk_across_pages(): void
    {
        $disk = Storage::fake('public');
        $emptyImage = 'categories/empty.jpg';
        $usedImage = 'categories/laptops.jpg';
        $disk->put($emptyImage, 'image');
        $disk->put($usedImage, 'image');
        $laptops = Category::query()->where('name', 'Laptops')->firstOrFail();
        $laptops->update(['image_path' => $usedImage]);
        $laptops->products()->update(['is_active' => false]);
        $productCount = Product::query()->count();

        foreach (range(1, 13) as $number) {
            Category::query()->create([
                'name' => "Empty category {$number}",
                'slug' => "empty-category-{$number}",
                'image_path' => $number === 13 ? $emptyImage : null,
            ]);
        }

        $index = route('admin.categories.index');
        $delete = route('admin.categories.destroy-empty');
        $this->actingAs($this->makeAdmin())->get($index)->assertOk()->assertSee('Delete all empty categories');

        $this->delete($delete)->assertRedirect($index)->assertSessionHas('success');

        $this->assertSame(0, Category::query()->doesntHave('products')->count());
        $this->assertModelExists($laptops);
        $this->assertDatabaseCount('products', $productCount);
        $disk->assertMissing($emptyImage);
        $disk->assertExists($usedImage);

        $this->delete($delete)->assertRedirect($index)->assertSessionHas('error', 'There are no empty categories to delete.');
    }

    public function test_product_validation_rejects_a_comparison_price_below_the_sale_price(): void
    {
        $admin = $this->makeAdmin();
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Invalid sale price',
                'price' => 50000,
                'compare_at_price' => 40000,
                'stock_quantity' => 1,
            ])
            ->assertSessionHasErrors('compare_at_price');
    }

    public function test_admin_can_upload_and_replace_a_product_image(): void
    {
        $disk = Storage::fake('public');

        $admin = $this->makeAdmin();
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Product with uploaded image',
                'price' => 45000,
                'stock_quantity' => 3,
                'is_active' => '1',
                'is_featured' => '1',
                'image' => UploadedFile::fake()->image('first.png', 320, 240),
            ])
            ->assertRedirect(route('admin.products.index'));

        $product = Product::query()->where('name', 'Product with uploaded image')->firstOrFail();
        $firstPath = $product->image_path;

        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('products/', $firstPath);
        $disk->assertExists($firstPath);
        $this->assertStringContainsString('/storage/'.$firstPath, $product->image);

        $this->get(route('home'))->assertOk();

        $this->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => $product->name,
            'price' => $product->price,
            'stock_quantity' => $product->stock_quantity,
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('replacement.webp', 400, 300),
        ])->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertNotSame($firstPath, $product->image_path);
        $disk->assertMissing($firstPath);
        $disk->assertExists($product->image_path);

        $replacementPath = $product->image_path;

        $this->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => $product->name,
            'price' => $product->price,
            'stock_quantity' => $product->stock_quantity,
            'remove_image' => '1',
        ])->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertNull($product->image_path);
        $disk->assertMissing($replacementPath);
    }

    public function test_admin_can_upload_and_remove_a_category_image(): void
    {
        $disk = Storage::fake('public');

        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Image category',
                'description' => 'Category with an uploaded image',
                'sort_order' => 99,
                'is_active' => '1',
                'image' => UploadedFile::fake()->image('category.jpg', 320, 240),
            ])
            ->assertRedirect(route('admin.categories.index'));

        $category = Category::query()->where('name', 'Image category')->firstOrFail();
        $imagePath = $category->image_path;

        $this->assertNotNull($imagePath);
        $disk->assertExists($imagePath);
        $this->get(route('home'))->assertOk();

        $this->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $disk->assertMissing($imagePath);
    }

    public function test_admin_can_create_update_and_delete_homepage_slides(): void
    {
        $disk = Storage::fake('public');

        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.slides.index'))
            ->assertOk()
            ->assertSee('A little more brilliant.');

        $this->post(route('admin.slides.store'), [
            'eyebrow' => 'A fresh offer',
            'title' => 'Meet your next laptop.',
            'description' => 'A new slide for the shop.',
            'button_text' => 'Shop laptops',
            'button_url' => '#featured',
            'sort_order' => 2,
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('laptop.png', 1200, 800),
        ])->assertRedirect(route('admin.slides.index'));

        $slide = HomepageSlide::query()->where('title', 'Meet your next laptop.')->firstOrFail();
        $this->assertNotNull($slide->image_path);
        $disk->assertExists($slide->image_path);
        $this->get(route('home'))->assertOk();
        $this->get(route('admin.slides.edit', $slide))
            ->assertOk()
            ->assertSee('Meet your next laptop.');

        $imagePath = $slide->image_path;

        $this->put(route('admin.slides.update', $slide), [
            'eyebrow' => 'Updated offer',
            'title' => 'A better laptop deal.',
            'description' => 'Updated slide copy.',
            'button_text' => 'See the deal',
            'button_url' => '/#deals',
            'sort_order' => 3,
        ])->assertRedirect(route('admin.slides.index'));

        $slide->refresh();
        $this->assertSame('A better laptop deal.', $slide->title);
        $this->assertSame($imagePath, $slide->image_path);
        $disk->assertExists($imagePath);

        $this->put(route('admin.slides.update', $slide), [
            'eyebrow' => 'Updated offer',
            'title' => 'A better laptop deal.',
            'description' => 'Updated slide copy.',
            'button_text' => 'See the deal',
            'button_url' => '/#deals',
            'sort_order' => 3,
            'is_active' => '0',
        ])->assertRedirect(route('admin.slides.index'));

        $this->get(route('home'))->assertOk();

        $this->delete(route('admin.slides.destroy', $slide))
            ->assertRedirect(route('admin.slides.index'));

        $this->assertDatabaseMissing('homepage_slides', ['id' => $slide->id]);
        $disk->assertMissing($imagePath);
    }

    public function test_homepage_slide_rejects_unsafe_button_urls(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->from(route('admin.slides.create'))
            ->post(route('admin.slides.store'), [
                'eyebrow' => 'Unsafe link',
                'title' => 'Unsafe slide',
                'description' => '',
                'button_text' => 'Open offer',
                'button_url' => 'javascript:alert(1)',
                'sort_order' => 2,
                'image_url' => 'https://example.com/slide.jpg',
            ])
            ->assertSessionHasErrors('button_url');

        $this->assertDatabaseMissing('homepage_slides', ['title' => 'Unsafe slide']);
    }

    public function test_admin_image_uploads_reject_non_image_files(): void
    {
        $disk = Storage::fake('public');

        $admin = $this->makeAdmin();
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.products.create'))
            ->post(route('admin.products.store'), [
                'category_id' => $category->id,
                'name' => 'Invalid image upload',
                'price' => 1000,
                'stock_quantity' => 1,
                'image' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('products', ['name' => 'Invalid image upload']);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_admin_creation_command_creates_an_admin_with_a_hashed_password(): void
    {
        $this->artisan('agilix:admin:create')
            ->expectsQuestion('Administrator name', 'Store Admin')
            ->expectsQuestion('Administrator email', 'STORE@example.com')
            ->expectsQuestion('Password (minimum 12 characters)', 'long-and-secure-password')
            ->expectsQuestion('Confirm password', 'long-and-secure-password')
            ->expectsOutputToContain('Administrator account created for store@example.com.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'store@example.com')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertNotSame('long-and-secure-password', $admin->password);
        $this->assertTrue(password_verify('long-and-secure-password', $admin->password));
    }

    public function test_admin_seeder_creates_a_configured_admin_without_resetting_existing_passwords(): void
    {
        Config::set([
            'admin.name' => 'Seeded Admin',
            'admin.email' => 'seeded@example.com',
            'admin.password' => 'a-secure-seeder-password',
        ]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'seeded@example.com')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('a-secure-seeder-password', $admin->password));

        Config::set('admin.password', 'a-different-seeder-password');
        $this->seed(AdminSeeder::class);

        $this->assertTrue(Hash::check('a-secure-seeder-password', $admin->refresh()->password));
    }

    public function test_admin_seeder_skips_when_credentials_are_unset(): void
    {
        Config::set([
            'admin.name' => null,
            'admin.email' => null,
            'admin.password' => null,
        ]);

        $this->artisan('db:seed', ['--class' => AdminSeeder::class])
            ->expectsOutputToContain('Admin seeding skipped.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('users', 0);
    }

    private function makeAdmin(array $attributes = []): User
    {
        $admin = User::factory()->create($attributes);
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }
}

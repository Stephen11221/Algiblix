<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminProductImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StorefrontSeeder::class);
    }

    public function test_product_import_requires_an_admin_account(): void
    {
        $this->get(route('admin.products.import'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.catalog-import'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.products.import.template'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.products.missing-specifications.export'))
            ->assertRedirect(route('admin.login'));

        $this->post(route('admin.products.import.store'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_import_a_catalogue_csv_and_download_the_image_template(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.catalog-import'))
            ->assertOk()
            ->assertSee('Import catalogue');

        $template = $this->actingAs($admin)
            ->get(route('admin.catalog-import.image-template'));
        $template->assertDownload('product-image-template.csv');
        $this->assertStringContainsString('product_name', $template->streamedContent());

        $this->actingAs($admin)
            ->post(route('admin.catalog-import.store'), [
                'catalog' => UploadedFile::fake()->createWithContent(
                    'UGREEN_catalogue.csv',
                    "Product,Price (KES),Category,Stock,Specifications,Description\n".
                    "UGREEN USB-C Hub,2400,UGREEN,12,USB-C hub specifications,USB-C hub description\n",
                ),
            ])
            ->assertRedirect(route('admin.catalog-import'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categories', ['name' => 'UGREEN']);
        $this->assertDatabaseHas('products', [
            'name' => 'UGREEN USB-C Hub',
            'price' => 2400,
            'stock_quantity' => 12,
        ]);
    }

    public function test_admin_can_download_an_excel_compatible_product_import_template(): void
    {
        $response = $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.import.template'));

        $response->assertDownload('product-import-template.csv');
        $this->assertSame(
            "name,category,price,stock_quantity,description,specifications,compare_at_price,badge,is_active,is_featured,is_new\n",
            $response->streamedContent(),
        );
    }

    public function test_products_page_shows_a_direct_excel_template_download_button(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Download Excel template')
            ->assertSee(route('admin.products.import.template'));
    }

    public function test_admin_can_import_and_update_products_from_csv(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.import'))
            ->assertOk()
            ->assertSee('Import products');

        $this->post(route('admin.products.import.store'), [
            'file' => UploadedFile::fake()->createWithContent(
                'products.csv',
                "name,category,price,stock_quantity,description,specifications,compare_at_price,badge,is_active,is_featured,is_new\n".
                'New Keyboard,Peripherals,4500,12,Compact keyboard,'.str_repeat('USB-C connection ', 10).",,New,1,0,1\n".
                'HP EliteBook 840 G11,Laptops,160000,15,Updated description,'.str_repeat('Intel processor ', 10).",,Top pick,1,0,1\n",
            ),
        ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Product import complete: 1 created, 1 updated.');

        $this->assertDatabaseHas('products', [
            'name' => 'New Keyboard',
            'price' => 4500,
            'stock_quantity' => 12,
            'is_featured' => false,
            'is_new' => true,
        ]);
        $this->assertDatabaseHas('products', [
            'name' => 'HP EliteBook 840 G11',
            'price' => 160000,
            'stock_quantity' => 15,
            'description' => 'Updated description',
            'specifications' => trim(str_repeat('Intel processor ', 10)),
            'compare_at_price' => 168000,
            'is_featured' => false,
            'is_new' => true,
        ]);
    }

    public function test_admin_can_import_only_specifications_for_an_existing_product(): void
    {
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();
        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Specs Only Laptop',
            'price' => 100000,
            'stock_quantity' => 4,
            'description' => 'The existing product description is correct.',
            'specifications' => null,
            'is_active' => true,
        ]);

        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'product-specifications.csv',
                    "name,specifications\n".
                    "Specs Only Laptop,Intel processor and 16 GB memory\n",
                ),
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Product import complete: 0 created, 1 updated.');

        $this->assertDatabaseHas('products', [
            'name' => 'Specs Only Laptop',
            'price' => 100000,
            'stock_quantity' => 4,
            'description' => 'The existing product description is correct.',
            'specifications' => 'Intel processor and 16 GB memory',
        ]);
    }

    public function test_product_import_creates_missing_categories_and_reuses_them_case_insensitively(): void
    {
        $this->actingAs($this->makeAdmin())
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'products.csv',
                    "name,category,price,stock_quantity\n".
                    "New Gadget,New Gadgets,4500,12\n".
                    "Another Gadget,NEW GADGETS,5000,2\n".
                    "HP EliteBook 840 G11,new gadgets,160000,15\n".
                    "Existing Category Product,lAPTOPS,6000,3\n",
                ),
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHas('success', 'Product import complete: 3 created, 1 updated.');

        $category = Category::query()->where('name', 'New Gadgets')->firstOrFail();
        $this->assertSame('new-gadgets', $category->slug);
        $this->assertTrue($category->is_active);
        $this->assertSame(1, Category::query()->whereRaw('LOWER(name) = ?', ['new gadgets'])->count());
        foreach (['New Gadget', 'Another Gadget', 'HP EliteBook 840 G11'] as $name) {
            $this->assertDatabaseHas('products', ['name' => $name, 'category_id' => $category->id]);
        }
        $this->assertDatabaseHas('products', [
            'name' => 'Existing Category Product',
            'category_id' => Category::query()->where('name', 'Laptops')->firstOrFail()->id,
        ]);
    }

    public function test_invalid_product_import_does_not_create_new_categories(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'products.csv',
                    "name,category,price,stock_quantity\n".
                    "New Gadget,New Gadgets,4500,12\n".
                    "Invalid Gadget,New Gadgets,not-a-price,2\n",
                ),
            ])
            ->assertRedirect(route('admin.products.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('categories', ['name' => 'New Gadgets']);
        $this->assertDatabaseMissing('products', ['name' => 'New Gadget']);
    }

    public function test_product_import_rejects_new_categories_with_conflicting_slugs(): void
    {
        Category::query()->create(['name' => 'Home Office', 'slug' => 'home-office']);

        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'products.csv',
                    "name,category,price,stock_quantity\n".
                    "Desk,Home-Office,4500,12\n",
                ),
            ])
            ->assertRedirect(route('admin.products.import'))
            ->assertSessionHasErrors([
                'file' => "Row 2: category 'Home-Office' generates a URL slug already in use.",
            ]);

        $this->assertDatabaseMissing('categories', ['name' => 'Home-Office']);
        $this->assertDatabaseMissing('products', ['name' => 'Desk']);
    }

    public function test_product_import_rejects_invalid_or_duplicate_new_category_slugs(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'products.csv',
                    "name,category,price,stock_quantity\n".
                    "Gadget A,Home Lab,4500,12\n".
                    "Gadget B,Home-Lab,5000,2\n".
                    "Gadget C,!!!,5000,2\n",
                ),
            ])
            ->assertRedirect(route('admin.products.import'))
            ->assertSessionHasErrors([
                'file' => "Row 3: category 'Home-Lab' generates a URL slug already in use.",
            ])
            ->assertSessionHasErrors([
                'file' => "Row 4: category '!!!' must have a valid name and URL slug.",
            ]);

        $this->assertDatabaseMissing('categories', ['name' => 'Home Lab']);
        $this->assertDatabaseMissing('products', ['name' => 'Gadget A']);
    }

    public function test_new_products_require_category_price_and_stock_quantity(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'product-specifications.csv',
                    "name,specifications\n".
                    "New Specs Laptop,Intel processor and 16 GB memory\n",
                ),
            ])
            ->assertRedirect(route('admin.products.import'))
            ->assertSessionHasErrors([
                'file' => 'Row 2: new products require category, price, and stock_quantity.',
            ]);

        $this->assertDatabaseMissing('products', ['name' => 'New Specs Laptop']);
    }

    public function test_admin_can_download_products_missing_specifications(): void
    {
        $category = Category::query()->create([
            'name' => 'Accessories',
            'slug' => 'accessories',
            'is_active' => true,
        ]);
        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Keyboard Missing Specs',
            'price' => 4500,
            'stock_quantity' => 10,
            'description' => str_repeat('Reliable ', 280),
            'specifications' => null,
            'is_active' => true,
        ]);
        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Keyboard With Specs',
            'price' => 4600,
            'stock_quantity' => 10,
            'description' => str_repeat('Reliable ', 280),
            'specifications' => str_repeat('Mechanical ', 150),
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->makeAdmin())
            ->get(route('admin.products.missing-specifications.export'));

        $response->assertDownload('products-missing-specifications.csv');
        $content = $response->streamedContent();
        $this->assertStringContainsString('name,category,price,stock_quantity,specifications', $content);
        $this->assertStringContainsString('Keyboard Missing Specs', $content);
        $this->assertStringNotContainsString('Keyboard With Specs', $content);
    }

    public function test_invalid_csv_rows_reject_the_entire_import(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.products.import'))
            ->post(route('admin.products.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'products.csv',
                    "name,category,price,stock_quantity\n".
                    "Should Not Be Added,Peripherals,4500,12\n".
                    "Invalid Product,Laptops,not-a-price,2\n",
                ),
            ])
            ->assertRedirect(route('admin.products.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('products', ['name' => 'Should Not Be Added']);
        $this->assertDatabaseMissing('products', ['name' => 'Invalid Product']);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }
}

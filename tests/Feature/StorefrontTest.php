<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StorefrontSeeder::class);
    }

    public function test_homepage_displays_active_slides_in_order_with_category_and_product_cards(): void
    {
        HomepageSlide::query()->where('title', 'Make room for more brilliant.')->update(['sort_order' => 0]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Make room for more brilliant.', 'A little more brilliant.'])
            ->assertSee('Next slide')
            ->assertSee('Shop by category')
            ->assertSee(route('catalog', ['category' => 'laptops']))
            ->assertSee('Promoted products')
            ->assertSee('HP EliteBook 840 G11')
            ->assertSee('Request a quote')
            ->assertSee('WhatsApp us');
    }

    public function test_admin_catalog_changes_appear_on_the_homepage(): void
    {
        $category = Category::query()->where('name', 'Laptops')->firstOrFail();
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();

        $product->update([
            'name' => 'HP EliteBook Admin Test',
            'price' => 99999,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('HP EliteBook Admin Test')
            ->assertSee('KSh 99,999');

        $category->update(['name' => 'Portable Computers']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Portable Computers');
    }

    public function test_inactive_products_and_categories_are_hidden_from_the_storefront(): void
    {
        Product::query()->where('name', 'HP EliteBook 840 G11')->update(['is_active' => false]);
        Category::query()->where('name', 'Laptops')->update(['is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('HP EliteBook 840 G11')
            ->assertDontSee('MacBook Air M3')
            ->assertDontSee('category-laptops');

        $this->get(route('catalog', ['category' => 'laptops']))
            ->assertOk()
            ->assertSee('No products match your selection')
            ->assertDontSee('MacBook Air M3');
    }

    public function test_single_active_slide_displays_without_carousel_controls(): void
    {
        HomepageSlide::query()->where('title', 'Make room for more brilliant.')->update(['is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('A little more brilliant.')
            ->assertDontSee('Make room for more brilliant.')
            ->assertDontSee('Next slide');
    }

    public function test_catalog_search_includes_products_that_are_not_promoted_or_new(): void
    {
        Product::query()->where('name', 'HP ProBook 440 G10')->update(['is_new' => false]);

        $this->get(route('catalog', ['category' => 'laptops', 'q' => 'probook']))
            ->assertOk()
            ->assertSee('HP ProBook 440 G10')
            ->assertDontSee('HP EliteBook 840 G11')
            ->assertDontSee('Logitech MX Keys S');
    }
}

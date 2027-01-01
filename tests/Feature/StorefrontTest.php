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
            ->assertSee('<meta http-equiv="refresh" content="60">', false)
            ->assertSeeInOrder(['Make room for more brilliant.', 'A little more brilliant.'])
            ->assertSee('Next slide')
            ->assertDontSee('Pause automatic slides')
            ->assertSee('Shop by category')
            ->assertSee(route('catalog', ['category' => 'laptops']))
            ->assertSee('Promoted products')
            ->assertSee('HP EliteBook 840 G11')
            ->assertSee('Add to cart, HP EliteBook 840 G11')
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
            ->assertDontSee('Pause automatic slides')
            ->assertDontSee('Next slide');
    }

    public function test_catalog_search_includes_products_that_are_not_promoted_or_new(): void
    {
        Product::query()->where('name', 'HP ProBook 440 G10')->update(['is_new' => false]);

        $this->get(route('catalog', ['category' => 'laptops', 'q' => 'probook']))
            ->assertOk()
            ->assertSee('HP ProBook 440 G10')
            ->assertSee('Add to cart, HP ProBook 440 G10')
            ->assertDontSee('HP EliteBook 840 G11')
            ->assertDontSee('Logitech MX Keys S');
    }

    public function test_catalog_lists_the_ten_additional_seeded_products(): void
    {
        $this->assertDatabaseCount('products', 18);

        $response = $this->get(route('catalog'))->assertOk();

        foreach ([
            'Lenovo ThinkPad X1 Carbon Gen 12',
            'Dell XPS 13',
            'ASUS ROG Zephyrus G14',
            'Dell OptiPlex 7020 SFF',
            'HP OMEN 40L Gaming Desktop',
            'AMD Ryzen 7 7800X3D Processor',
            'Samsung 990 PRO 2TB SSD',
            'Logitech MX Master 3S',
            'Samsung Galaxy S24',
            'Anker 737 Power Bank',
        ] as $productName) {
            $response->assertSee($productName);
        }
    }

    public function test_product_cards_link_to_a_public_detail_page_with_purchase_actions(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->update([
            'description' => 'Full laptop description.',
            'specifications' => '32 GB memory and a 512 GB solid state drive.',
            'gallery_image_paths' => ['products/elitebook-side.webp'],
        ]);
        $page = route('products.show', $product);

        foreach ([route('home'), route('catalog', ['q' => 'HP EliteBook 840 G11'])] as $storefront) {
            $this->get($storefront)->assertOk()
                ->assertSee('href="'.$page.'" aria-label="View HP EliteBook 840 G11"', false)
                ->assertSee('href="'.$page.'">HP EliteBook 840 G11</a>', false);
        }

        $this->get($page)->assertOk()
            ->assertSee('HP EliteBook 840 G11 | Agilix')
            ->assertSee('Full laptop description.')
            ->assertSee('32 GB memory and a 512 GB solid state drive.')
            ->assertSee('/storage/products/elitebook-side.webp')
            ->assertSee('KSh 158,000')
            ->assertSee('Add to cart, HP EliteBook 840 G11')
            ->assertSee('class="button button--cart product-card__add"', false)
            ->assertSee('Request a quote for HP EliteBook 840 G11');

        $this->from($page)->post(route('cart.store', $product))->assertRedirect($page.'#cart');
        $this->get($page)->assertSee('1 × HP EliteBook 840 G11');
    }

    public function test_product_pages_do_not_show_pinterest_image_search(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->update(['name' => 'HP & <Pro> + Test']);

        foreach ([route('home'), route('catalog'), route('products.show', $product)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('Find images on Pinterest');
        }
    }

    public function test_direct_product_links_hide_unpublished_and_nonexistent_products(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $page = route('products.show', $product);

        $product->update(['is_active' => false]);
        $this->get($page)->assertNotFound();

        $product->update(['is_active' => true]);
        $product->category->update(['is_active' => false]);
        $this->get($page)->assertNotFound();

        $this->get(route('products.show', 999999))->assertNotFound();
    }

    public function test_catalog_card_discloses_the_full_description_without_a_preview(): void
    {
        $description = 'Replacement board for the HP ZBook. '.str_repeat('Check the part number before ordering. ', 8).'Ask about <board> compatibility.';

        Product::query()->where('name', 'HP ProBook 440 G10')->update([
            'description' => $description,
            'image_url' => null,
        ]);

        $this->get(route('catalog', ['q' => 'HP ProBook 440 G10']))
            ->assertOk()
            ->assertSee('No image available')
            ->assertDontSee('Replacement board for the HP ZBook. Check the part number before ordering. Check the part number…')
            ->assertSeeInOrder([
                '<details',
                '<summary',
                'Read full description',
                '</summary>',
                e($description),
                '</details>',
                'Request a quote',
            ], false);
    }

    public function test_catalog_displays_published_products_with_missing_details(): void
    {
        $product = Product::query()->where('name', 'HP ProBook 440 G10')->firstOrFail();
        $product->update([
            'description' => null,
            'specifications' => null,
            'image_path' => null,
            'image_url' => null,
            'gallery_image_paths' => null,
            'is_new' => false,
        ]);

        $this->get(route('catalog', ['category' => 'laptops', 'q' => 'probook']))
            ->assertOk()
            ->assertSee('No image available')
            ->assertSee('Add to cart, HP ProBook 440 G10')
            ->assertSee('Request a quote');

        $this->get(route('products.show', $product))->assertOk()
            ->assertSee('HP ProBook 440 G10')
            ->assertSee('No image available');
    }

    public function test_product_card_uses_available_specs_and_gallery_image_when_primary_details_are_missing(): void
    {
        Product::query()->where('name', 'HP EliteBook 840 G11')->update([
            'description' => null,
            'specifications' => '32 GB memory with a 512 GB solid state drive.',
            'image_path' => null,
            'image_url' => null,
            'gallery_image_paths' => ['products/elitebook-side.webp'],
        ]);

        foreach ([route('home'), route('catalog', ['q' => 'elitebook'])] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('/storage/products/elitebook-side.webp')
                ->assertSeeInOrder([
                    '<details class="product-card__description">',
                    'Read specifications',
                    '</summary>',
                    '32 GB memory with a 512 GB solid state drive.',
                    '</details>',
                ], false);
        }
    }

    public function test_adding_a_product_again_increases_its_quantity_across_storefront_pages(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $catalog = route('catalog', ['category' => 'laptops']);

        $this->from(route('home'))->post(route('cart.store', $product))
            ->assertRedirect(route('home').'#cart');
        $this->from($catalog)->post(route('cart.store', $product))
            ->assertRedirect($catalog.'#cart');

        $product->update(['price' => 160000]);

        $this->get($catalog)
            ->assertOk()
            ->assertSee('Cart (2)')
            ->assertSee('2 × HP EliteBook 840 G11')
            ->assertSee('Subtotal KSh 320,000');
    }

    public function test_cart_quantity_can_be_updated_and_the_item_removed(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $catalog = route('catalog');

        $this->withSession(['cart' => [$product->id => 1]])
            ->from($catalog)->patch(route('cart.update', $product), ['quantity' => 3])
            ->assertRedirect($catalog.'#cart');

        $this->get($catalog)->assertSee('3 × HP EliteBook 840 G11');

        $this->delete(route('cart.destroy', $product))->assertRedirect($catalog.'#cart');

        $this->get($catalog)->assertSee('Your cart is empty.');
    }

    public function test_navbar_cart_control_renders_an_offcanvas_dialog_with_current_items(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();

        $this->withSession(['cart' => [$product->id => 2]])
            ->get(route('catalog'))
            ->assertOk()
            ->assertSee('Cart (2)')
            ->assertSee('data-cart-open aria-controls="cart" aria-haspopup="dialog" aria-expanded="false"', false)
            ->assertSee('<dialog class="cart-drawer" id="cart"', false)
            ->assertSee('aria-label="Close cart"', false)
            ->assertSee('2 × HP EliteBook 840 G11', false)
            ->assertSee('Subtotal KSh 316,000');
    }

    public function test_cart_rejects_invalid_quantities_and_updates_to_items_it_does_not_contain(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $catalog = route('catalog');
        $update = route('cart.update', $product);

        $this->patch($update, ['quantity' => 3])->assertNotFound();

        $this->withSession(['cart' => [$product->id => 2]])
            ->from($catalog)->patch($update, ['quantity' => 0])
            ->assertRedirect($catalog.'#cart')
            ->assertSessionHasErrorsIn('cart', ['quantity']);

        $this->get($catalog)->assertSee('Cart (2)');
    }

    public function test_cart_hides_products_whose_category_is_no_longer_active(): void
    {
        $product = Product::query()->where('name', 'HP EliteBook 840 G11')->firstOrFail();
        $product->category->update(['is_active' => false]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('cart.store', $product))->assertNotFound();

        $this->get(route('catalog'))
            ->assertOk()
            ->assertSee('Your cart is empty.')
            ->assertDontSee($product->name);
    }
}

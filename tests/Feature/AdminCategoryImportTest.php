<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\StorefrontSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminCategoryImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StorefrontSeeder::class);
    }

    public function test_category_import_and_template_require_an_admin_account(): void
    {
        $this->get(route('admin.categories.import'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('admin.categories.import.template'))
            ->assertRedirect(route('admin.login'));

        $this->post(route('admin.categories.import.store'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_download_a_category_import_template(): void
    {
        $response = $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.import.template'));

        $response->assertDownload('category-import-template.csv');
        $this->assertSame(
            "name,description,image_url,sort_order,is_active\n",
            $response->streamedContent(),
        );
    }

    public function test_admin_can_import_and_update_categories_from_csv(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get(route('admin.categories.import'))
            ->assertOk()
            ->assertSee('Import categories');

        $this->post(route('admin.categories.import.store'), [
            'file' => UploadedFile::fake()->createWithContent(
                'categories.csv',
                "name,description,image_url,sort_order,is_active\n".
                "Office essentials,Tools for your desk,,10,1\n".
                "Laptops,Portable computers,,1,0\n",
            ),
        ])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Category import complete: 1 created, 1 updated.');

        $this->assertDatabaseHas('categories', [
            'name' => 'Office essentials',
            'slug' => 'office-essentials',
            'description' => 'Tools for your desk',
            'sort_order' => 10,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('categories', [
            'name' => 'Laptops',
            'slug' => 'laptops',
            'description' => 'Portable computers',
            'sort_order' => 1,
            'is_active' => false,
        ]);
    }

    public function test_invalid_category_rows_reject_the_entire_import(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.categories.import'))
            ->post(route('admin.categories.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'categories.csv',
                    "name,description,image_url,sort_order,is_active\n".
                    "Must not be added,Valid category,,10,1\n".
                    "Laptops,This description exceeds the category description limit of 160 characters and therefore makes this row invalid because it is deliberately much longer than the allowed size for a category description,,,1\n",
                ),
            ])
            ->assertRedirect(route('admin.categories.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('categories', ['name' => 'Must not be added']);
        $this->assertDatabaseHas('categories', [
            'name' => 'Laptops',
            'description' => 'For work & play',
        ]);
    }

    public function test_category_import_rejects_duplicate_generated_slugs(): void
    {
        $this->actingAs($this->makeAdmin())
            ->from(route('admin.categories.import'))
            ->post(route('admin.categories.import.store'), [
                'file' => UploadedFile::fake()->createWithContent(
                    'categories.csv',
                    "name\n".
                    "Audio Gear\n".
                    "Audio-Gear\n",
                ),
            ])
            ->assertRedirect(route('admin.categories.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('categories', ['name' => 'Audio Gear']);
        $this->assertDatabaseMissing('categories', ['name' => 'Audio-Gear']);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }
}

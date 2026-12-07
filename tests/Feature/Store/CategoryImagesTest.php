<?php

namespace Tests\Feature\Store;

use App\Livewire\Admin\CategoryManager;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Each placement has its own picture (homepage tile vs header menu), and empty categories stay out of sight. */
class CategoryImagesTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $slug, array $attrs = []): Category
    {
        return Category::create(['name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'is_active' => true, 'is_featured' => true] + $attrs);
    }

    public function test_header_menu_uses_its_own_image_and_falls_back_to_the_tile_image(): void
    {
        $bags = $this->category('leather-bags', ['image_path' => 'categories/bags-tile.jpg', 'menu_image_path' => 'categories/bags-menu.jpg']);
        $belts = $this->category('leather-belts', ['image_path' => 'categories/belts-tile.jpg']);
        foreach ([$bags, $belts] as $parent) {
            $child = Category::create(['name' => $parent->name.' child', 'slug' => $parent->slug.'-child', 'parent_id' => $parent->id, 'is_active' => true]);
            Product::factory()->create(['category_id' => $child->id]);
        }

        $this->assertStringEndsWith('categories/bags-menu.jpg', $bags->menuImageUrl());
        $this->assertStringEndsWith('categories/belts-tile.jpg', $belts->menuImageUrl());

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('categories/bags-menu.jpg', $html);
        $this->assertStringContainsString('categories/bags-tile.jpg', $html);
        $this->assertStringContainsString('categories/belts-tile.jpg', $html);
    }

    public function test_categories_without_published_products_are_hidden_from_homepage_tiles_and_header(): void
    {
        $bags = $this->category('leather-bags');
        Product::factory()->create(['category_id' => $bags->id]);
        $belts = $this->category('leather-belts');
        $casual = Category::create(['name' => 'Casual Belts', 'slug' => 'casual-belts', 'parent_id' => $belts->id, 'is_active' => true]);
        Product::factory()->create(['category_id' => $casual->id]); // published in a subcategory counts
        $wallets = $this->category('leather-wallets');
        Product::factory()->draft()->create(['category_id' => $wallets->id]); // drafts do not

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('categories/leather-bags"', $html);
        $this->assertStringContainsString('categories/leather-belts"', $html);
        $this->assertStringNotContainsString('categories/leather-wallets"', $html);
        $this->get('/categories/leather-wallets')->assertOk(); // the page itself still exists
    }

    public function test_admin_can_upload_a_separate_menu_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $c = $this->category('leather-bags', ['image_path' => 'categories/old-tile.jpg']);

        Livewire::actingAs($admin)->test(CategoryManager::class)->call('edit', $c->id)
            ->set('menuImage', UploadedFile::fake()->image('menu.jpg', 640, 900))->call('save')->assertHasNoErrors();

        $c->refresh();
        $this->assertSame('categories/old-tile.jpg', $c->image_path, 'tile image untouched');
        $this->assertNotNull($c->menu_image_path);
        Storage::disk('public')->assertExists($c->menu_image_path);
    }
}

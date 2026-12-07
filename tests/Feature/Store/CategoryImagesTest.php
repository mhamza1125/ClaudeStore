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

/** Each placement has its own picture (homepage tile vs header menu); empty categories still show. */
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

    public function test_categories_without_products_still_show_on_homepage_header_and_footer(): void
    {
        // Owner, 2026-12-07 (D15): empty categories are shown, not hidden.
        $this->category('leather-wallets');

        $html = $this->get('/')->assertOk()->getContent();
        $header = substr($html, 0, strpos($html, '</header>'));
        $footer = substr($html, strpos($html, '<footer'));
        $this->assertStringContainsString('categories/leather-wallets"', $header);
        $this->assertStringContainsString('categories/leather-wallets"', $footer);
        $main = substr($html, strlen($header), strpos($html, '<footer') - strlen($header));
        $this->assertStringContainsString('categories/leather-wallets"', $main, 'homepage collections tile');
    }

    public function test_five_collections_are_laid_out_two_on_top_and_three_below(): void
    {
        foreach (['bags', 'rugs', 'belts', 'wallets', 'accessories'] as $i => $slug) {
            $this->category($slug, ['sort_order' => $i]);
        }
        $html = $this->get('/')->assertOk()->getContent();
        $grid = substr($html, strpos($html, 'aria-labelledby="cat-heading"'));
        $grid = substr($grid, 0, strpos($grid, '</section>'));

        $this->assertStringContainsString('lg:grid-cols-6', $grid);
        preg_match_all('~<li class="([^"]+)"~', $grid, $m);
        $this->assertCount(5, $m[1]);
        foreach ($m[1] as $i => $classes) {
            $this->assertStringContainsString($i < 2 ? 'lg:col-span-3' : 'lg:col-span-2', $classes, "tile $i");
        }
        $this->assertStringContainsString('col-span-2', explode(' ', $m[1][0])[0], 'phones: first tile full width');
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

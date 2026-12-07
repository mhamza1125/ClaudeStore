<?php

namespace Tests\Feature\Store;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Product detail gallery: whole images in a fixed frame, a bounded thumbnail rail, prev/next. */
class ProductGalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function productWithImages(int $count): Product
    {
        $product = Product::factory()->create();
        for ($i = 0; $i < $count; $i++) {
            // Alternate landscape and portrait photos, as the live catalogue has both.
            [$w, $h] = $i % 2 ? [896, 1200] : [1376, 768];
            $product->images()->create(['disk' => 'local', 'path' => "product-display/{$product->id}/{$i}.webp", 'status' => 'approved', 'source' => 'upload', 'sort_order' => $i, 'width' => $w, 'height' => $h]);
        }

        return $product;
    }

    /** The gallery markup only: from its opening tag to the end of its zoom view. */
    private function gallery(Product $product): string
    {
        $html = $this->get('/products/'.$product->slug)->assertOk()->getContent();
        $start = strpos($html, 'x-data="gallery(');
        $end = strpos($html, '</template>', (int) $start);
        $this->assertNotFalse($start, 'gallery rendered');
        $this->assertNotFalse($end, 'gallery closed');

        return substr($html, $start, $end - $start);
    }

    /** Requirement change (owner, 2026-12-07): the detail page shows each photo in its own proportions, no square frame. */
    public function test_main_image_keeps_its_original_proportions(): void
    {
        $gallery = $this->gallery($this->productWithImages(3));

        $this->assertStringContainsString('width="1376" height="768"', $gallery, 'landscape photo keeps its ratio');
        $this->assertStringContainsString('width="896" height="1200"', $gallery, 'portrait photo keeps its ratio');
        $this->assertStringContainsString('calc(78vh * 1.7917)', $gallery, 'the frame starts at the ratio of the first photo');
        $this->assertStringContainsString('[1.7917,0.7467,1.7917]', $gallery, 'and follows the active photo');
        $this->assertStringNotContainsString('aspect-square', $gallery, 'no square frame on the detail page');
        $this->assertStringNotContainsString('/square/', $gallery, 'no padded square rendition on the detail page');
        $this->assertStringNotContainsString('square-photo', $gallery);
        $this->assertStringNotContainsString('object-cover', $gallery, 'no photo is cropped');
        $this->assertStringContainsString('minmax(0,1fr)', $gallery, 'the main column cannot overflow sideways');
    }

    public function test_thumbnails_sit_in_their_own_scrollable_rail(): void
    {
        $gallery = $this->gallery($this->productWithImages(18));

        $this->assertMatchesRegularExpression('/x-ref="rail"[^>]*sm:absolute sm:inset-0[^>]*sm:overflow-y-auto/', $gallery);
        $this->assertSame(18, substr_count($gallery, 'role="tab"'));
        $this->assertStringContainsString('data-index="17"', $gallery);
    }

    public function test_several_images_get_previous_next_and_a_counter(): void
    {
        $gallery = $this->gallery($this->productWithImages(3));

        $this->assertStringContainsString('aria-label="Previous image"', $gallery);
        $this->assertStringContainsString('aria-label="Next image"', $gallery);
        $this->assertStringContainsString('/ 3', $gallery);
    }

    public function test_a_single_image_has_no_navigation(): void
    {
        $gallery = $this->gallery($this->productWithImages(1));

        $this->assertStringNotContainsString('Previous image', $gallery);
        $this->assertStringNotContainsString('/ 1', $gallery);
    }

    /** A merged listing: one lead photo plus photos per design (variant). */
    public function test_without_a_chosen_option_every_design_photo_is_shown(): void
    {
        $product = Product::factory()->create();
        $a = $product->variants()->create(['sku' => 'D-A', 'name' => 'Design A', 'is_active' => true]);
        $b = $product->variants()->create(['sku' => 'D-B', 'name' => 'Design B', 'is_active' => true]);
        foreach ([[null, 'lead'], [$a->id, 'a1'], [$a->id, 'a2'], [$b->id, 'b1']] as $i => [$variant, $name]) {
            $product->images()->create(['variant_id' => $variant, 'disk' => 'local', 'path' => "product-display/{$product->id}/{$name}.webp", 'status' => 'approved', 'source' => 'upload', 'sort_order' => $i, 'alt' => "photo-{$name}"]);
        }

        $all = \Livewire\Livewire::test(\App\Livewire\Store\ProductPurchase::class, ['product' => $product]);
        foreach (['lead', 'a1', 'a2', 'b1'] as $name) {
            $all->assertSee("photo-{$name}");
        }

        // Choosing a design: the lead photo and that design's photos (its own first), not the other design's.
        $picked = \Livewire\Livewire::test(\App\Livewire\Store\ProductPurchase::class, ['product' => $product])->set('variantId', $b->id);
        $picked->assertSee('photo-b1')->assertSee('photo-lead')->assertDontSee('photo-a1');
    }

    public function test_listing_cards_show_the_whole_photo_in_a_square(): void
    {
        $product = $this->productWithImages(1);
        $html = $this->get('/products')->assertOk()->getContent();
        $card = substr($html, (int) strpos($html, '<article class="product-card'), 3000);

        $this->assertStringContainsString('class="square-photo"', $card);
        $this->assertStringContainsString('pm-photo', $card, 'the whole product is visible');
        $this->assertStringContainsString('/square/', $card, 'the card uses the padded square rendition');
        $this->assertStringNotContainsString('object-cover', $card);
        $this->assertStringContainsString($product->name, $card);

        // The square and "whole photo" rules themselves live in the stylesheet.
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('/\.square-photo \{[^}]*aspect-square/', $css);
        $this->assertMatchesRegularExpression('/\.square-photo \.pm-photo \{[^}]*object-fit: contain/', $css);
    }

    public function test_the_retired_product_import_api_is_gone(): void
    {
        $this->postJson('/api/product-drafts')->assertNotFound();
        $this->postJson('/api/product-updates/anything')->assertNotFound();
    }
}

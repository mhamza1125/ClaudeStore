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
            $product->images()->create(['disk' => 'local', 'path' => "product-display/{$product->id}/{$i}.webp", 'status' => 'approved', 'source' => 'upload', 'sort_order' => $i]);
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

    public function test_main_image_is_shown_whole_in_a_fixed_frame(): void
    {
        $gallery = $this->gallery($this->productWithImages(3));

        $this->assertStringContainsString('aspect-square', $gallery);
        $this->assertStringContainsString('object-contain', $gallery);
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

    public function test_the_retired_product_import_api_is_gone(): void
    {
        $this->postJson('/api/product-drafts')->assertNotFound();
        $this->postJson('/api/product-updates/anything')->assertNotFound();
    }
}

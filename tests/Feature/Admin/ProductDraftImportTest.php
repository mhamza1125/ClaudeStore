<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** POST /api/product-drafts: create-only, draft-only product import used by the product inbox workflow. */
class ProductDraftImportTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['store.product_import.token' => self::TOKEN]);
        Category::query()->create(['name' => 'Formal Belts', 'slug' => 'formal-belts', 'is_active' => true]);
    }

    private function png(): UploadedFile
    {
        $img = imagecreatetruecolor(600, 600);
        imagefill($img, 0, 0, imagecolorallocate($img, 120, 70, 40));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('front.png', ob_get_clean());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'sku' => 'LM-BLT-CLASSIC-BRN',
            'name' => 'Classic Full-Grain Leather Dress Belt',
            'category_slug' => 'formal-belts',
            'short_description' => 'A 35 mm full-grain dress belt with a brushed nickel buckle.',
            'description' => 'Long description.',
            'material' => 'Full-grain cowhide leather',
            'leather_type' => 'Full-grain',
            'dimensions' => '35 mm wide; sizes 30-44 in',
            'hardware' => 'Brushed nickel pin buckle',
            'finishing' => 'Burnished, painted edges',
            'packaging' => 'Polybag; gift box on request',
            'lead_time' => '25-35 days',
            'base_price' => '9.50',
            'moq' => 100,
            'order_multiple' => 10,
            'price_tiers' => [['min_qty' => 100, 'price' => '9.50'], ['min_qty' => 500, 'price' => '8.25']],
            'specifications' => [['label' => 'Width', 'value' => '35 mm']],
            'meta_title' => 'Full-Grain Leather Dress Belt | Wholesale',
            'meta_description' => 'Wholesale full-grain leather dress belts from Sialkot.',
            'reviewer_notes' => 'Price and MOQ are estimates from market research.',
            'images' => [
                ['file' => $this->png(), 'view_type' => 'front', 'alt' => 'Brown leather dress belt, front', 'edited' => '1'],
                ['file' => $this->png(), 'view_type' => 'detail', 'alt' => 'Buckle detail', 'edited' => '0'],
            ],
        ], $overrides);
    }

    private function send(array $payload, ?string $token = self::TOKEN)
    {
        return $this->withHeaders(array_filter(['Authorization' => $token ? 'Bearer '.$token : null, 'Accept' => 'application/json']))
            ->post('/api/product-drafts', $payload);
    }

    public function test_creates_a_draft_product_with_images_and_tiers(): void
    {
        $this->send($this->payload())->assertCreated()
            ->assertJsonPath('sku', 'LM-BLT-CLASSIC-BRN')
            ->assertJsonPath('status', 'draft');

        $product = Product::query()->sole();
        $this->assertSame('draft', $product->status);
        $this->assertNull($product->published_at);
        $this->assertSame('classic-full-grain-leather-dress-belt', $product->slug);
        $this->assertSame('formal-belts', $product->category->slug);
        $this->assertSame(950, $product->base_price_cents);
        $this->assertSame(100, $product->moq);
        $this->assertSame('Full-Grain Leather Dress Belt | Wholesale', $product->meta_title);
        $this->assertSame([['label' => 'Width', 'value' => '35 mm']], $product->specifications);
        $this->assertSame([100 => 950, 500 => 825], $product->priceTiers()->orderBy('min_qty')->pluck('unit_price_cents', 'min_qty')->all());

        $images = ProductImage::query()->orderBy('sort_order')->get();
        $this->assertCount(2, $images);
        // Edited (background-removed / refined) images need a person's approval; untouched photos do not.
        $this->assertSame(['pending_review', 'approved'], $images->pluck('status')->all());
        $this->assertSame(['processed', 'upload'], $images->pluck('source')->all());
        $this->assertSame('Brown leather dress belt, front', $images[0]->alt);
        Storage::disk('local')->assertExists($images[0]->original_path);
        Storage::disk('local')->assertExists($images[0]->path);

        $log = AuditLog::query()->where('action', 'product.draft_imported')->sole();
        $this->assertStringContainsString('Price and MOQ are estimates', $log->description);
    }

    public function test_status_cannot_be_set_to_published(): void
    {
        $this->send($this->payload(['status' => 'published']))->assertCreated();

        $this->assertSame('draft', Product::query()->sole()->status);
    }

    public function test_an_existing_sku_is_never_changed(): void
    {
        $existing = Product::factory()->create(['sku' => 'LM-BLT-CLASSIC-BRN', 'name' => 'Owner edited name', 'status' => 'published']);

        $this->send($this->payload())->assertStatus(409)->assertJsonPath('product_id', $existing->id);

        $this->assertSame('Owner edited name', $existing->fresh()->name);
        $this->assertSame('published', $existing->fresh()->status);
        $this->assertSame(1, Product::query()->count());
        $this->assertSame(0, ProductImage::query()->count());
    }

    public function test_slug_clash_gets_a_numbered_slug(): void
    {
        Product::factory()->create(['slug' => 'classic-full-grain-leather-dress-belt']);

        $this->send($this->payload())->assertCreated();

        $this->assertSame('classic-full-grain-leather-dress-belt-2', Product::query()->where('sku', 'LM-BLT-CLASSIC-BRN')->value('slug'));
    }

    public function test_invalid_payload_creates_nothing(): void
    {
        $this->send($this->payload(['category_slug' => 'no-such-category']))->assertStatus(422)->assertJsonValidationErrors('category_slug');
        $this->send($this->payload(['images' => [['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'view_type' => 'front']]]))
            ->assertStatus(422);

        $this->assertSame(0, Product::query()->count());
    }

    public function test_wrong_or_missing_token_is_rejected(): void
    {
        $this->send($this->payload(), 'wrong-token-0123456789abcdef0123456789abcdef')->assertStatus(401);
        $this->send($this->payload(), null)->assertStatus(401);

        $this->assertSame(0, Product::query()->count());
    }

    public function test_endpoint_is_off_without_a_strong_token(): void
    {
        config(['store.product_import.token' => null]);
        $this->send($this->payload())->assertNotFound();

        config(['store.product_import.token' => 'short']);
        $this->send($this->payload(), 'short')->assertNotFound();

        $this->assertSame(0, Product::query()->count());
    }
}

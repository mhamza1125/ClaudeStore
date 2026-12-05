<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * POST /api/product-updates/{slug}: adds new photos to an EXISTING product, hides (never
 * deletes) its old photos and optionally sets a temporary price. Owner-approved 2026-12-05
 * for the cow rug image refresh.
 */
class ProductImageUpdateImportTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['store.product_import.token' => self::TOKEN]);
    }

    private function png(): UploadedFile
    {
        $img = imagecreatetruecolor(600, 400);
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('rug.png', ob_get_clean());
    }

    private function product(): Product
    {
        $product = Product::factory()->create([
            'name' => 'Tricolor Hair-On Cowhide Rug', 'slug' => 'tricolor-hair-on-cowhide-rug', 'status' => 'published',
            'published_at' => now()->subWeek(), 'base_price_cents' => 15000,
        ]);
        foreach ([1, 2] as $i) {
            $product->images()->create(['disk' => 'local', 'path' => "product-display/old{$i}.webp", 'original_disk' => 'local',
                'original_path' => "product-originals/old{$i}.jpg", 'status' => 'approved', 'source' => 'upload', 'sort_order' => $i]);
        }

        return $product;
    }

    private function send(string $slug, array $payload, ?string $token = self::TOKEN)
    {
        return $this->withHeaders(array_filter(['Authorization' => $token ? 'Bearer '.$token : null, 'Accept' => 'application/json']))
            ->post("/api/product-updates/{$slug}", $payload);
    }

    public function test_replaces_photos_by_hiding_old_ones_and_sets_a_temporary_price(): void
    {
        $product = $this->product();
        $oldIds = $product->images()->pluck('id')->all();

        $this->send('tricolor-hair-on-cowhide-rug', [
            'replace_images' => '1',
            'base_price' => '120.00',
            'price_tiers' => [['min_qty' => 5, 'price' => '110.00']],
            'reviewer_notes' => 'Temporary price.',
            'images' => [
                ['file' => $this->png(), 'view_type' => 'front', 'alt' => 'Tricolor cowhide rug', 'edited' => '0'],
                ['file' => $this->png(), 'view_type' => 'front', 'alt' => 'Second hide', 'edited' => '0'],
            ],
        ])->assertOk()->assertJsonPath('images_added', 2)->assertJsonPath('images_hidden', 2);

        $product->refresh();
        // Old photos are kept (restorable in Admin), just no longer shown.
        $this->assertSame(['rejected', 'rejected'], ProductImage::query()->whereIn('id', $oldIds)->pluck('status')->all());
        $this->assertSame(4, ProductImage::query()->count());
        $this->assertSame(['Tricolor cowhide rug', 'Second hide'], $product->approvedImages()->pluck('alt')->all());
        $this->assertSame(12000, $product->base_price_cents);
        $this->assertSame([5 => 11000], $product->priceTiers()->pluck('unit_price_cents', 'min_qty')->all());
        // Name, slug and status are never changed by this endpoint.
        $this->assertSame('Tricolor Hair-On Cowhide Rug', $product->name);
        $this->assertSame('tricolor-hair-on-cowhide-rug', $product->slug);
        $this->assertSame('published', $product->status);

        $log = AuditLog::query()->where('action', 'product.images_replaced')->sole();
        $this->assertSame($oldIds, $log->changes['hidden_image_ids']);
        $this->assertSame(['from' => 15000, 'to' => 12000], $log->changes['base_price_cents']);
    }

    public function test_without_replace_the_old_photos_stay_visible_and_price_is_untouched(): void
    {
        $product = $this->product();

        $this->send('tricolor-hair-on-cowhide-rug', ['images' => [['file' => $this->png()]]])->assertOk();

        $this->assertSame(3, $product->approvedImages()->count());
        $this->assertSame(15000, $product->fresh()->base_price_cents);
    }

    public function test_a_failed_image_leaves_the_product_unchanged(): void
    {
        $product = $this->product();

        $this->send('tricolor-hair-on-cowhide-rug', [
            'replace_images' => '1', 'base_price' => '1.00',
            'images' => [['file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]],
        ])->assertStatus(422);

        $this->assertSame(2, $product->approvedImages()->count());
        $this->assertSame(15000, $product->fresh()->base_price_cents);
    }

    public function test_unknown_product_and_missing_images_are_rejected(): void
    {
        $this->send('no-such-rug', ['images' => [['file' => $this->png()]]])->assertNotFound();
        $this->product();
        $this->send('tricolor-hair-on-cowhide-rug', ['replace_images' => '1'])->assertStatus(422)->assertJsonValidationErrors('images');

        $this->assertSame(2, ProductImage::query()->where('status', 'approved')->count());
    }

    public function test_needs_the_token_and_is_off_without_one(): void
    {
        $this->product();
        $this->send('tricolor-hair-on-cowhide-rug', ['images' => [['file' => $this->png()]]], 'wrong-token-0123456789abcdef0123456789abcdef')->assertStatus(401);

        config(['store.product_import.token' => null]);
        $this->send('tricolor-hair-on-cowhide-rug', ['images' => [['file' => $this->png()]]])->assertNotFound();

        $this->assertSame(2, ProductImage::query()->count());
    }
}

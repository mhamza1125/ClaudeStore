<?php

namespace App\Services;

use App\Enums\ImageViewType;
use App\Images\ImageStorage;
use App\Jobs\OptimizeProductImage;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates ONE new product (draft, or published on request) from a product-inbox draft
 * (docs/PRODUCT_INBOX.md). Create-only: it never updates or deletes an existing product or category. The caller
 * has already validated the payload and checked that the SKU is free.
 */
class ProductDraftImport
{
    private const TEXT_FIELDS = [
        'name', 'short_description', 'description', 'material', 'leather_type', 'dimensions', 'hardware',
        'finishing', 'packaging', 'lead_time', 'meta_title', 'meta_description', 'product_code',
    ];

    public function __construct(private ImageStorage $storage) {}

    /** @param array<string,mixed> $data validated payload */
    public function create(array $data): Product
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($data, &$stored) {
                $publish = filter_var($data['publish'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $product = Product::create([
                    ...collect($data)->only(self::TEXT_FIELDS)->filter(fn ($v) => $v !== null && $v !== '')->all(),
                    'sku' => $data['sku'],
                    'slug' => $this->uniqueSlug($data['name']),
                    'category_id' => $this->category($data)->id,
                    'base_price_cents' => Money::parse((string) ($data['base_price'] ?? '')),
                    'moq' => (int) ($data['moq'] ?? 1),
                    'order_multiple' => (int) ($data['order_multiple'] ?? 1),
                    'availability' => $data['availability'] ?? 'made_to_order',
                    'price_on_request' => (bool) ($data['price_on_request'] ?? false),
                    'customizable' => (bool) ($data['customizable'] ?? true),
                    'quote_enabled' => true,
                    'public_pricing' => true,
                    'specifications' => array_values($data['specifications'] ?? []) ?: null,
                    // Draft unless the owner asked to publish directly ("publish": true).
                    'status' => $publish ? 'published' : 'draft',
                    'published_at' => $publish ? now() : null,
                ]);

                if ($tiers = $data['price_tiers'] ?? []) {
                    app(PriceTierSync::class)->sync($product, collect($tiers)->map(fn ($t) => [
                        'variant_id' => null, 'customer_group_id' => null,
                        'min_qty' => (int) $t['min_qty'], 'unit_price_cents' => Money::parse((string) $t['price']),
                    ])->unique('min_qty')->values()->all());
                }

                foreach ($data['images'] ?? [] as $img) {
                    $edited = filter_var($img['edited'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $view = ImageViewType::tryFrom((string) ($img['view_type'] ?? ''));
                    $image = $this->storage->storeUpload($product, $img['file'], [
                        'view_type' => $view,
                        'alt' => $img['alt'] ?? ($view ? $product->name.' — '.$view->label() : $product->name),
                        'source' => $edited ? 'processed' : 'upload',
                        'provider_notes' => $edited ? 'Edited by the product inbox workflow. Compare with the original photo before approving.' : null,
                    ]);
                    $stored[] = $image->original_path;
                    // Processed in this request (no queue worker on shared hosting). Edited images
                    // are drafts that a person approves (docs/IMAGES.md accuracy policy).
                    OptimizeProductImage::dispatchSync($image, $edited ? 'pending_review' : 'approved');
                    if ($image->fresh()->status === 'failed') {
                        throw new \RuntimeException('An image could not be processed.');
                    }
                    $stored[] = $image->fresh()->path;
                }

                AuditLogger::log('product.draft_imported', $product, trim(ucfirst($product->status)." {$product->sku} created by the product inbox workflow. ".Str::limit((string) ($data['reviewer_notes'] ?? ''), 2000)));

                return $product;
            });
        } catch (Throwable $e) {
            // The rows rolled back; remove the files written for them so nothing is orphaned.
            foreach (array_filter($stored) as $path) {
                Storage::disk(ImageStorage::ORIGINALS_DISK)->delete($path);
            }
            throw $e;
        }
    }

    /** The category by slug; created (active, under its parent) only if it does not exist yet. Never edited. */
    private function category(array $data): Category
    {
        return Category::query()->firstOrCreate(['slug' => $data['category_slug']], [
            'name' => $data['category_name'] ?? Str::headline($data['category_slug']),
            'parent_id' => filled($data['category_parent_slug'] ?? null) ? Category::query()->where('slug', $data['category_parent_slug'])->value('id') : null,
            'is_active' => true,
            'sort_order' => 99,
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $i = 2;
        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}

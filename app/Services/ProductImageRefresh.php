<?php

namespace App\Services;

use App\Enums\ImageViewType;
use App\Images\ImageStorage;
use App\Jobs\OptimizeProductImage;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Adds new photos to an EXISTING product from the product inbox (docs/PRODUCT_INBOX.md) and,
 * on request, hides its previous photos and sets a temporary price. Owner-approved exception
 * to the no-overwrite rule (2026-12-05, cow rug image refresh), kept reversible:
 * - old photos are marked "rejected", never deleted (restore them in Admin → Products → Images);
 * - name, slug, status and every other field are untouched;
 * - the audit log keeps the hidden image IDs and the old price.
 */
class ProductImageRefresh
{
    public function __construct(private ImageStorage $storage) {}

    /** @return array{added:int, hidden:int} */
    public function apply(Product $product, array $data): array
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($product, $data, &$stored) {
                $product = Product::query()->lockForUpdate()->findOrFail($product->id);
                $changes = [];

                $hiddenIds = [];
                if (filter_var($data['replace_images'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $hiddenIds = $product->images()->where('status', 'approved')->pluck('id')->all();
                }

                $added = 0;
                foreach ($data['images'] as $img) {
                    $edited = filter_var($img['edited'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $view = ImageViewType::tryFrom((string) ($img['view_type'] ?? ''));
                    $image = $this->storage->storeUpload($product, $img['file'], [
                        'view_type' => $view,
                        'alt' => $img['alt'] ?? $product->name,
                        'source' => $edited ? 'processed' : 'upload',
                    ]);
                    $stored[] = $image->original_path;
                    OptimizeProductImage::dispatchSync($image, $edited ? 'pending_review' : 'approved');
                    $image->refresh();
                    if ($image->status === 'failed') {
                        throw new \RuntimeException('An image could not be processed.');
                    }
                    $stored[] = $image->path;
                    $added++;
                }

                if ($hiddenIds) {
                    $product->images()->whereKey($hiddenIds)->update(['status' => 'rejected']);
                    $changes['hidden_image_ids'] = $hiddenIds;
                }

                if (filled($data['base_price'] ?? null)) {
                    $new = Money::parse((string) $data['base_price']);
                    if ($new !== $product->base_price_cents) {
                        $changes['base_price_cents'] = ['from' => $product->base_price_cents, 'to' => $new];
                        $product->update(['base_price_cents' => $new]);
                    }
                }
                if (! empty($data['price_tiers'])) {
                    $scope = fn ($q) => $q->whereNull('variant_id')->whereNull('customer_group_id');
                    $old = $product->priceTiers()->where($scope)->get(['min_qty', 'unit_price_cents'])->toArray();
                    app(PriceTierSync::class)->sync($product, collect($data['price_tiers'])->map(fn ($t) => [
                        'variant_id' => null, 'customer_group_id' => null,
                        'min_qty' => (int) $t['min_qty'], 'unit_price_cents' => Money::parse((string) $t['price']),
                    ])->unique('min_qty')->values()->all(), $scope);
                    $changes['price_tiers'] = ['from' => $old, 'to' => $product->priceTiers()->where($scope)->get(['min_qty', 'unit_price_cents'])->toArray()];
                }

                AuditLogger::log('product.images_replaced', $product,
                    trim("Product inbox: {$added} photo(s) added, ".count($hiddenIds).' hidden (kept, restorable). '.($data['reviewer_notes'] ?? '')),
                    $changes);

                return ['added' => $added, 'hidden' => count($hiddenIds)];
            });
        } catch (Throwable $e) {
            foreach (array_filter($stored) as $path) {
                Storage::disk(ImageStorage::ORIGINALS_DISK)->delete($path);
            }
            throw $e;
        }
    }
}

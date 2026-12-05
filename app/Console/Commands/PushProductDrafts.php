<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends finished product-inbox drafts (product-inbox/<folder>/draft.json) to the live site's
 * POST /api/product-drafts endpoint (docs/PRODUCT_INBOX.md). Runs on the owner's computer;
 * it never reads or writes the local database. A pushed folder moves to product-inbox/_done/.
 */
class PushProductDrafts extends Command
{
    protected $signature = 'products:push-drafts
        {--only= : Push just this folder name}
        {--dry-run : Check the drafts and show what would be sent, without sending}';

    protected $description = 'Upload finished product-inbox folders to the live site (new products, or new photos for existing ones)';

    /** draft.json keys sent to the site. Anything else (keywords, research notes) stays local. */
    private const FIELDS = [
        'sku', 'name', 'category_slug', 'product_code', 'short_description', 'description', 'material', 'leather_type',
        'dimensions', 'hardware', 'finishing', 'packaging', 'lead_time', 'meta_title', 'meta_description', 'base_price',
        'moq', 'order_multiple', 'availability', 'price_on_request', 'customizable', 'price_tiers', 'specifications',
        'reviewer_notes', 'publish', 'category_name', 'category_parent_slug',
    ];

    /** Sent when draft.json has "update_slug" (new photos / temporary price for an existing product). */
    private const UPDATE_FIELDS = ['replace_images', 'base_price', 'price_tiers', 'reviewer_notes'];

    public function handle(): int
    {
        $inbox = (string) config('store.product_import.inbox');
        $base = rtrim((string) config('store.product_import.url'), '/');
        $token = (string) config('store.product_import.token');

        if (! $this->option('dry-run')) {
            if ($base === '' || strlen($token) < 32) {
                $this->error('Set PRODUCT_IMPORT_URL and PRODUCT_IMPORT_TOKEN (at least 32 characters) in .env first.');

                return self::FAILURE;
            }
            $host = (string) parse_url($base, PHP_URL_HOST);
            $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test');
            if (parse_url($base, PHP_URL_SCHEME) !== 'https' && ! $local) {
                $this->error('PRODUCT_IMPORT_URL must use https:// so the token and images are encrypted in transit.');

                return self::FAILURE;
            }
        }

        $folders = collect(File::isDirectory($inbox) ? File::directories($inbox) : [])
            ->filter(fn ($d) => ! str_starts_with(basename($d), '_') && ! str_starts_with(basename($d), '.'))
            ->when($this->option('only'), fn ($c, $only) => $c->filter(fn ($d) => basename($d) === $only))
            ->filter(fn ($d) => File::exists($d.'/draft.json'))
            ->values();

        if ($folders->isEmpty()) {
            $this->info('No drafts are ready (no product-inbox/<folder>/draft.json).');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($folders as $dir) {
            $name = basename($dir);
            try {
                [$fields, $files] = $this->prepare($dir);
            } catch (\InvalidArgumentException $e) {
                $this->error("{$name}: {$e->getMessage()}");
                $failed++;

                continue;
            }

            $update = $fields['update_slug'] ?? null;
            unset($fields['update_slug']);
            $label = $update ? "update of {$update}" : "{$fields['sku']} \"{$fields['name']}\"";

            if ($this->option('dry-run')) {
                $this->line("{$name}: OK. Would send {$label} with ".count($files).' image(s).');

                continue;
            }

            try {
                $request = Http::withToken($token)->acceptJson()->timeout(180)->asMultipart();
                foreach ($files as $key => $path) {
                    $request = $request->attach($key, File::get($path), basename($path));
                }
                $endpoint = $update ? '/api/product-updates/'.rawurlencode($update) : '/api/product-drafts';
                $response = $request->post($base.$endpoint, $this->flatten($fields));
            } catch (Throwable $e) {
                $this->error("{$name}: could not reach the site ({$e->getMessage()}).");
                $failed++;

                continue;
            }

            if ($response->status() === 201 || ($update && $response->status() === 200)) {
                File::put($dir.'/pushed.json', json_encode([
                    'product_id' => $response->json('id'), 'sku' => $response->json('sku'), 'status' => $response->json('status'),
                    'edit_url' => $response->json('edit_url'), 'pushed_at' => now()->toIso8601String(),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                File::ensureDirectoryExists($inbox.'/_done');
                $target = $inbox.'/_done/'.$name;
                if (File::exists($target)) {
                    $target .= '-'.now()->format('Ymd-His');
                }
                File::moveDirectory($dir, $target);
                $this->info(match (true) {
                    (bool) $update => "{$name}: updated, ".$response->json('images_added').' photo(s) added, '.$response->json('images_hidden').' old photo(s) hidden: '.$response->json('url'),
                    $response->json('status') === 'published' => "{$name}: published. Edit: ".$response->json('edit_url'),
                    default => "{$name}: draft created. Review and publish: ".$response->json('edit_url'),
                });
            } elseif ($response->status() === 409) {
                $this->warn("{$name}: SKU {$fields['sku']} already exists on the site. Nothing was changed. Use a new SKU in draft.json.");
                $failed++;
            } elseif ($response->status() === 422) {
                $this->error("{$name}: the site rejected the draft:");
                foreach ((array) $response->json('errors') as $field => $messages) {
                    $this->line("  - {$field}: ".implode(' ', (array) $messages));
                }
                $failed++;
            } else {
                $this->error("{$name}: the site answered HTTP {$response->status()}.".($response->status() === 404 ? ' Is PRODUCT_IMPORT_TOKEN set on the live site?' : ''));
                $failed++;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{0: array<string,mixed>, 1: array<string,string>} fields and "images[i][file]" => path */
    private function prepare(string $dir): array
    {
        $draft = json_decode((string) File::get($dir.'/draft.json'), true);
        if (! is_array($draft)) {
            throw new \InvalidArgumentException('draft.json is not valid JSON.');
        }
        $update = filled($draft['update_slug'] ?? null);
        foreach ($update ? ['update_slug'] : ['sku', 'name', 'category_slug'] as $required) {
            if (blank($draft[$required] ?? null)) {
                throw new \InvalidArgumentException("draft.json is missing \"{$required}\".");
            }
        }

        $fields = array_intersect_key($draft, array_flip($update ? [...self::UPDATE_FIELDS, 'update_slug'] : self::FIELDS));
        $files = [];
        $root = realpath($dir);
        foreach (array_values((array) ($draft['images'] ?? [])) as $i => $img) {
            $path = realpath($dir.'/'.($img['file'] ?? ''));
            if ($path === false || ! is_file($path)) {
                throw new \InvalidArgumentException('image "'.($img['file'] ?? '').'" was not found.');
            }
            if (! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
                throw new \InvalidArgumentException('image "'.$img['file'].'" is outside the product folder.');
            }
            $files["images[{$i}][file]"] = $path;
            $fields['images'][$i] = array_intersect_key($img, array_flip(['view_type', 'alt', 'edited']));
        }

        return [$fields, $files];
    }

    /** Nested arrays to multipart names: price_tiers[0][min_qty] => 100; booleans to 1/0. */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";
            if (is_array($value)) {
                $out += $this->flatten($value, $name);
            } elseif ($value !== null) {
                $out[$name] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }

        return $out;
    }
}

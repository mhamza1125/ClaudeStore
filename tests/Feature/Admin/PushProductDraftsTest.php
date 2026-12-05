<?php

namespace Tests\Feature\Admin;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** `products:push-drafts`: sends finished product-inbox drafts to the live site's draft endpoint. */
class PushProductDraftsTest extends TestCase
{
    private const TOKEN = 'test-token-0123456789abcdef0123456789abcdef';

    private string $inbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inbox = storage_path('framework/testing/product-inbox-'.uniqid());
        File::ensureDirectoryExists($this->inbox);
        config([
            'store.product_import.inbox' => $this->inbox,
            'store.product_import.url' => 'https://shop.example.com',
            'store.product_import.token' => self::TOKEN,
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->inbox);
        parent::tearDown();
    }

    private function makeDraft(string $folder, array $overrides = []): string
    {
        $dir = $this->inbox.'/'.$folder;
        File::ensureDirectoryExists($dir.'/final');
        $img = imagecreatetruecolor(400, 400);
        ob_start();
        imagepng($img);
        File::put($dir.'/final/01-front.png', ob_get_clean());
        File::put($dir.'/draft.json', json_encode(array_merge([
            'sku' => 'LM-BLT-TEST',
            'name' => 'Test Belt',
            'category_slug' => 'formal-belts',
            'moq' => 100,
            'price_on_request' => false,
            'price_tiers' => [['min_qty' => 100, 'price' => '9.50']],
            'specifications' => [['label' => 'Width', 'value' => '35 mm']],
            'keywords' => ['leather belt'], // kept locally for reference, not sent
            'images' => [['file' => 'final/01-front.png', 'view_type' => 'front', 'alt' => 'Front', 'edited' => true]],
        ], $overrides)));

        return $dir;
    }

    public function test_pushes_a_ready_draft_and_files_it_under_done(): void
    {
        Http::fake(['shop.example.com/api/product-drafts' => Http::response(['id' => 7, 'sku' => 'LM-BLT-TEST', 'status' => 'draft', 'edit_url' => 'https://shop.example.com/admin/products/7/edit'], 201)]);
        $this->makeDraft('belt-test');

        $this->artisan('products:push-drafts')->expectsOutputToContain('https://shop.example.com/admin/products/7/edit')->assertSuccessful();

        Http::assertSent(function (Request $r) {
            $names = collect($r->data())->pluck('name')->all();

            return $r->url() === 'https://shop.example.com/api/product-drafts'
                && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN)
                && in_array('price_tiers[0][min_qty]', $names, true)
                && in_array('images[0][file]', $names, true)
                && in_array('images[0][edited]', $names, true)
                && ! in_array('keywords', $names, true)
                && ! collect($names)->contains(fn ($n) => str_starts_with($n, 'keywords'));
        });
        $this->assertDirectoryDoesNotExist($this->inbox.'/belt-test');
        $receipt = json_decode(File::get($this->inbox.'/_done/belt-test/pushed.json'), true);
        $this->assertSame(7, $receipt['product_id']);
    }

    public function test_publish_and_new_category_fields_are_sent(): void
    {
        Http::fake(['*' => Http::response(['id' => 8, 'sku' => 'LM-BLT-TEST', 'status' => 'published', 'edit_url' => 'https://shop.example.com/admin/products/8/edit'], 201)]);
        $this->makeDraft('strap', ['publish' => true, 'category_slug' => 'leather-watch-straps', 'category_name' => 'Leather Watch Straps', 'category_parent_slug' => 'leather-accessories']);

        $this->artisan('products:push-drafts')->expectsOutputToContain('published')->assertSuccessful();

        Http::assertSent(function (Request $r) {
            $parts = collect($r->data())->pluck('contents', 'name');

            return $parts['publish'] === '1' && $parts['category_name'] === 'Leather Watch Straps' && $parts['category_parent_slug'] === 'leather-accessories';
        });
    }

    public function test_update_folders_go_to_the_update_endpoint(): void
    {
        Http::fake(['shop.example.com/api/product-updates/tricolor-hair-on-cowhide-rug' => Http::response(['id' => 3, 'slug' => 'tricolor-hair-on-cowhide-rug', 'images_added' => 1, 'images_hidden' => 6, 'url' => 'https://shop.example.com/products/tricolor-hair-on-cowhide-rug'], 200)]);
        $dir = $this->makeDraft('rug-tricolor');
        File::put($dir.'/draft.json', json_encode([
            'update_slug' => 'tricolor-hair-on-cowhide-rug', 'replace_images' => true, 'base_price' => '120.00',
            'name' => 'ignored', 'sku' => 'ignored',
            'images' => [['file' => 'final/01-front.png', 'view_type' => 'front', 'alt' => 'Rug', 'edited' => false]],
        ]));

        $this->artisan('products:push-drafts')->expectsOutputToContain('updated')->assertSuccessful();

        Http::assertSent(function (Request $r) {
            $names = collect($r->data())->pluck('name')->all();

            return str_ends_with($r->url(), '/api/product-updates/tricolor-hair-on-cowhide-rug')
                && in_array('replace_images', $names, true) && in_array('base_price', $names, true)
                && ! in_array('name', $names, true) && ! in_array('sku', $names, true);
        });
        $this->assertFileExists($this->inbox.'/_done/rug-tricolor/pushed.json');
    }

    public function test_folders_without_a_draft_are_skipped(): void
    {
        File::ensureDirectoryExists($this->inbox.'/wallet-new');
        File::put($this->inbox.'/wallet-new/notes.md', 'wallet');

        $this->artisan('products:push-drafts')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDirectoryExists($this->inbox.'/wallet-new');
    }

    public function test_a_conflict_leaves_the_folder_in_place(): void
    {
        Http::fake(['*' => Http::response(['message' => 'This SKU already exists. Nothing was changed.', 'product_id' => 3], 409)]);
        $this->makeDraft('belt-test');

        $this->artisan('products:push-drafts')->expectsOutputToContain('already exists')->assertFailed();

        $this->assertFileExists($this->inbox.'/belt-test/draft.json');
        $this->assertFileDoesNotExist($this->inbox.'/belt-test/pushed.json');
    }

    public function test_dry_run_sends_nothing(): void
    {
        $this->makeDraft('belt-test');

        $this->artisan('products:push-drafts', ['--dry-run' => true])->expectsOutputToContain('belt-test')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDirectoryExists($this->inbox.'/belt-test');
    }

    public function test_image_paths_must_stay_inside_the_product_folder(): void
    {
        File::put($this->inbox.'/secret.txt', 'x');
        $this->makeDraft('belt-test', ['images' => [['file' => '../secret.txt', 'view_type' => 'front']]]);

        $this->artisan('products:push-drafts')->expectsOutputToContain('outside the product folder')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_refuses_plain_http_to_a_remote_site_and_never_prints_the_token(): void
    {
        config(['store.product_import.url' => 'http://shop.example.com']);
        $this->makeDraft('belt-test');

        $this->artisan('products:push-drafts')->expectsOutputToContain('https')->doesntExpectOutputToContain(self::TOKEN)->assertFailed();

        Http::assertNothingSent();
    }

    public function test_requires_url_and_token(): void
    {
        config(['store.product_import.token' => null]);
        $this->makeDraft('belt-test');

        $this->artisan('products:push-drafts')->expectsOutputToContain('PRODUCT_IMPORT_TOKEN')->assertFailed();

        Http::assertNothingSent();
    }
}

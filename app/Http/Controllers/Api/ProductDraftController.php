<?php

namespace App\Http\Controllers\Api;

use App\Enums\Availability;
use App\Enums\ImageViewType;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ProductDraftImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Receives drafts from the product inbox workflow (docs/PRODUCT_INBOX.md).
 * Creates new products only: an existing SKU is reported back and never touched. Draft by
 * default; published when the request says "publish" (owner decision 2026-12-05).
 */
class ProductDraftController extends Controller
{
    public function store(Request $request, ProductDraftImport $import): JsonResponse
    {
        // Token checked by VerifyProductImportToken (routes/api.php).
        $money = ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:255'],
            // An unknown category is created only when its name is given (create-only, never edited).
            'category_slug' => ['required', 'alpha_dash', 'max:255', Rule::when(! $request->filled('category_name'), [Rule::exists('categories', 'slug')])],
            'category_name' => ['nullable', 'string', 'max:255'],
            'category_parent_slug' => ['nullable', Rule::exists('categories', 'slug')],
            'publish' => ['nullable', 'boolean'],
            'product_code' => ['nullable', 'string', 'max:64'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'material' => ['nullable', 'string', 'max:255'],
            'leather_type' => ['nullable', 'string', 'max:255'],
            'dimensions' => ['nullable', 'string', 'max:255'],
            'hardware' => ['nullable', 'string', 'max:255'],
            'finishing' => ['nullable', 'string', 'max:255'],
            'packaging' => ['nullable', 'string', 'max:255'],
            'lead_time' => ['nullable', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'base_price' => $money,
            'moq' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'order_multiple' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'availability' => ['nullable', Rule::enum(Availability::class)],
            'price_on_request' => ['nullable', 'boolean'],
            'customizable' => ['nullable', 'boolean'],
            'price_tiers' => ['nullable', 'array', 'max:10'],
            'price_tiers.*.min_qty' => ['required', 'integer', 'min:1', 'max:10000000'],
            'price_tiers.*.price' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'specifications' => ['nullable', 'array', 'max:30'],
            'specifications.*.label' => ['required', 'string', 'max:80'],
            'specifications.*.value' => ['required', 'string', 'max:255'],
            'reviewer_notes' => ['nullable', 'string', 'max:5000'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*.file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360', 'dimensions:min_width=300,min_height=300'],
            'images.*.view_type' => ['nullable', Rule::enum(ImageViewType::class)],
            'images.*.alt' => ['nullable', 'string', 'max:255'],
            'images.*.edited' => ['nullable', 'boolean'],
        ]);

        $existing = Product::query()->where('sku', $data['sku'])->first();
        if ($existing || \App\Models\ProductVariant::query()->where('sku', $data['sku'])->exists()) {
            return response()->json(['message' => 'This SKU already exists. Nothing was changed.', 'product_id' => $existing?->id], 409);
        }

        $product = $import->create($data);

        return response()->json([
            'id' => $product->id,
            'sku' => $product->sku,
            'slug' => $product->slug,
            'status' => $product->status,
            'edit_url' => route('admin.products.edit', $product),
        ], 201);
    }
}

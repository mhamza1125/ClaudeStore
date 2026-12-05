<?php

namespace App\Http\Controllers\Api;

use App\Enums\ImageViewType;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ProductImageRefresh;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Product inbox: new photos (and optionally a temporary price) for an existing product.
 * See App\Services\ProductImageRefresh for what may change. Token: VerifyProductImportToken.
 */
class ProductUpdateController extends Controller
{
    public function store(Request $request, Product $product, ProductImageRefresh $refresh): JsonResponse
    {
        $data = $request->validate([
            'replace_images' => ['nullable', 'boolean'],
            'base_price' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'price_tiers' => ['nullable', 'array', 'max:10'],
            'price_tiers.*.min_qty' => ['required', 'integer', 'min:1', 'max:10000000'],
            'price_tiers.*.price' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'reviewer_notes' => ['nullable', 'string', 'max:2000'],
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*.file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360', 'dimensions:min_width=300,min_height=300'],
            'images.*.view_type' => ['nullable', Rule::enum(ImageViewType::class)],
            'images.*.alt' => ['nullable', 'string', 'max:255'],
            'images.*.edited' => ['nullable', 'boolean'],
        ]);

        $result = $refresh->apply($product, $data);

        return response()->json([
            'id' => $product->id,
            'slug' => $product->slug,
            'images_added' => $result['added'],
            'images_hidden' => $result['hidden'],
            'url' => route('products.show', $product),
            'edit_url' => route('admin.products.edit', $product),
        ]);
    }
}

<?php

use App\Http\Controllers\Api\ProductDraftController;
use App\Http\Controllers\Api\ProductUpdateController;
use App\Http\Middleware\VerifyProductImportToken;
use Illuminate\Support\Facades\Route;

/*
| Machine-to-machine endpoints (stateless "api" middleware group: no session, no CSRF),
| served under /api. Each endpoint authenticates itself.
*/

// Product inbox workflow (docs/PRODUCT_INBOX.md). Off unless PRODUCT_IMPORT_TOKEN is set.
Route::middleware([VerifyProductImportToken::class, 'throttle:20,1'])->group(function () {
    Route::post('/product-drafts', [ProductDraftController::class, 'store'])->name('api.product-drafts.store');
    Route::post('/product-updates/{product:slug}', [ProductUpdateController::class, 'store'])->name('api.product-updates.store');
});

<?php

use App\Http\Controllers\Api\ProductDraftController;
use Illuminate\Support\Facades\Route;

/*
| Machine-to-machine endpoints (stateless "api" middleware group: no session, no CSRF),
| served under /api. Each endpoint authenticates itself; see the controller.
*/

// Product inbox workflow (docs/PRODUCT_INBOX.md). Off unless PRODUCT_IMPORT_TOKEN is set.
Route::post('/product-drafts', [ProductDraftController::class, 'store'])
    ->middleware('throttle:20,1')->name('api.product-drafts.store');

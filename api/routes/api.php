<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ShopifyConnectController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/login', [AuthController::class, 'login']);
// Passwordless: email a one-time code, then exchange it for a token.
Route::post('/login/code', [AuthController::class, 'requestCode'])->middleware('throttle:5,1');
Route::post('/login/code/verify', [AuthController::class, 'verifyCode'])->middleware('throttle:10,1');

// Shopify OAuth callback (hit by the browser on redirect — no bearer token; the
// request's authenticity is proven by the HMAC + state nonce).
Route::get('/shopify/callback', [ShopifyConnectController::class, 'callback']);
Route::get('/shopify/install/{app?}', [ShopifyConnectController::class, 'install'])->where('app', '[a-z0-9-]+');

// Public self-serve connect: a partner shares /connect/{token} with a store
// owner who installs the app themselves (no login). Scoped to that partner.
Route::get('/public/partners/{token}', [ShopifyConnectController::class, 'publicShow']);
Route::post('/public/partners/{token}/connect', [ShopifyConnectController::class, 'publicConnect']);

// Authenticated
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Consolidated data — internal staff with the view permission OR a partner
    // admin (scoped to their own store in the controllers).
    Route::middleware('view_data')->group(function () {
        Route::get('/stats', [StatsController::class, 'index']);
        Route::get('/stats/timeseries', [StatsController::class, 'timeseries']);
        // These return customer names/emails, so every request is audit-logged.
        Route::middleware('log_pii')->group(function () {
            Route::get('/orders', [SalesOrderController::class, 'index']);
            Route::get('/orders/{order}', [SalesOrderController::class, 'show']);
            Route::get('/payouts', [PayoutController::class, 'index']);
            Route::get('/payouts/{payout}', [PayoutController::class, 'show']);
        });
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::get('/connections', [StoreController::class, 'index']);
    });

    // Managing store connections + triggering syncs — staff with the permission.
    Route::middleware(['staff', 'permission:manage connections'])->group(function () {
        Route::post('/shopify/connect', [ShopifyConnectController::class, 'connect']);
        Route::get('/shopify/apps', [ShopifyConnectController::class, 'apps']);
        Route::post('/connections', [StoreController::class, 'store']);
        Route::put('/connections/{connection}', [StoreController::class, 'update']);
        Route::delete('/connections/{connection}', [StoreController::class, 'destroy']);
        Route::post('/connections/{connection}/sync', [StoreController::class, 'sync']);
    });

    // Staff (admin) management + partner management — admins only.
    Route::middleware(['staff', 'permission:manage users'])->group(function () {
        // Internal staff accounts.
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/roles', [UserController::class, 'roles']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Partner management (separate area): partner orgs, their stores, their
        // admin logins (with roles), polling, and "view as partner".
        Route::get('/partners', [PartnerController::class, 'index']);
        Route::get('/partners/{partner}', [PartnerController::class, 'show']);
        Route::post('/partners', [PartnerController::class, 'store']);
        Route::put('/partners/{partner}', [PartnerController::class, 'update']);
        Route::delete('/partners/{partner}', [PartnerController::class, 'destroy']);
        Route::post('/partners/{partner}/stores', [PartnerController::class, 'attachStore']);
        Route::delete('/partners/{partner}/stores/{store}', [PartnerController::class, 'detachStore']);
        Route::post('/partners/{partner}/users', [PartnerController::class, 'storeUser']);
        Route::put('/partner-users/{partnerUser}', [PartnerController::class, 'updateUser']);
        Route::delete('/partner-users/{partnerUser}', [PartnerController::class, 'destroyUser']);
        Route::post('/partner-users/{partnerUser}/impersonate', [PartnerController::class, 'impersonate']);
    });
});

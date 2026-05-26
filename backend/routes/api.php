<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/', fn () => response()->json([
        'name' => 'Peace Elite Trading API',
        'version' => 'v1',
        'documentation' => '/docs/openapi.yaml',
        'endpoints' => [
            'auth' => [
                'POST /api/v1/auth/register',
                'POST /api/v1/auth/login',
                'POST /api/v1/auth/logout',
                'GET /api/v1/me',
            ],
            'listings' => [
                'GET /api/v1/listings',
                'POST /api/v1/listings',
                'GET /api/v1/listings/{id}',
                'PUT /api/v1/listings/{id}',
                'POST /api/v1/listings/{id}/submit-review',
                'POST /api/v1/listings/{id}/images',
            ],
            'orders' => [
                'POST /api/v1/orders',
                'GET /api/v1/orders',
                'GET /api/v1/orders/{id}',
                'POST /api/v1/orders/{id}/mock-pay',
                'POST /api/v1/orders/{id}/delivery',
                'POST /api/v1/orders/{id}/confirm',
                'POST /api/v1/orders/{id}/dispute',
            ],
            'admin' => [
                'GET /api/v1/admin/listings/pending',
                'POST /api/v1/admin/listings/{id}/approve',
                'POST /api/v1/admin/listings/{id}/reject',
                'GET /api/v1/admin/orders',
                'POST /api/v1/admin/disputes/{id}/resolve',
                'GET /api/v1/admin/users',
                'POST /api/v1/admin/users/{id}/disable',
            ],
        ],
    ]));

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::get('/listings', [ListingController::class, 'index']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);

    Route::middleware('api.token')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::post('/listings', [ListingController::class, 'store']);
        Route::put('/listings/{listing}', [ListingController::class, 'update']);
        Route::post('/listings/{listing}/submit-review', [ListingController::class, 'submitReview']);
        Route::post('/listings/{listing}/images', [ListingController::class, 'storeImage']);

        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::post('/orders/{order}/mock-pay', [OrderController::class, 'mockPay']);
        Route::post('/orders/{order}/delivery', [OrderController::class, 'deliver']);
        Route::post('/orders/{order}/confirm', [OrderController::class, 'confirm']);
        Route::post('/orders/{order}/dispute', [OrderController::class, 'dispute']);

        Route::prefix('admin')->middleware('admin')->group(function (): void {
            Route::get('/listings/pending', [AdminController::class, 'pendingListings']);
            Route::post('/listings/{listing}/approve', [AdminController::class, 'approveListing']);
            Route::post('/listings/{listing}/reject', [AdminController::class, 'rejectListing']);
            Route::get('/orders', [AdminController::class, 'orders']);
            Route::post('/disputes/{dispute}/resolve', [AdminController::class, 'resolveDispute']);
            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users/{user}/disable', [AdminController::class, 'disableUser']);
        });
    });
});

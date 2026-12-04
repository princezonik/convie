<?php

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\InternalOrderController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\VendorOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth.service')->group(function () {
    Route::post('/checkout', [CheckoutController::class, 'store']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id');
    Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id');
    Route::post('/orders/{id}/sub-orders/{subOrderId}/confirm-delivery', [OrderController::class, 'confirmDelivery'])->whereNumber(['id', 'subOrderId']);

    Route::middleware('role:vendor_owner')->prefix('vendor/orders')->group(function () {
        Route::get('/', [VendorOrderController::class, 'index']);
        Route::get('/{id}', [VendorOrderController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/ship', [VendorOrderController::class, 'ship'])->whereNumber('id');
    });
});

Route::prefix('internal/orders')->middleware('internal')->group(function () {
    Route::get('/{id}', [InternalOrderController::class, 'show']);
    Route::post('/{id}/sub-orders/{subOrderId}/refund', [InternalOrderController::class, 'refund'])->whereNumber(['id', 'subOrderId']);
});

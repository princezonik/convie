<?php

use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['auth.service', 'role:admin'])->group(function () {
    Route::get('/vendors', [AdminController::class, 'vendors']);
    Route::get('/vendors/{id}', [AdminController::class, 'vendor'])->whereNumber('id');
    Route::post('/vendors/{id}/{action}', [AdminController::class, 'vendorAction'])->whereNumber('id')->whereIn('action', ['approve', 'reject', 'suspend', 'reinstate']);

    Route::get('/products', [AdminController::class, 'products']);
    Route::post('/products/{id}/{action}', [AdminController::class, 'productAction'])->whereNumber('id')->whereIn('action', ['approve', 'reject']);

    Route::get('/orders/{id}', [AdminController::class, 'order']);
    Route::post('/orders/{orderId}/sub-orders/{subOrderId}/refund', [AdminController::class, 'refund'])->whereNumber(['orderId', 'subOrderId']);

    Route::post('/payouts/vendors/{vendorId}/hold', [AdminController::class, 'holdPayouts'])->whereNumber('vendorId');
    Route::delete('/payouts/vendors/{vendorId}/hold', [AdminController::class, 'releasePayouts'])->whereNumber('vendorId');

    Route::post('/reviews/{id}/hide', [AdminController::class, 'hideReview'])->whereNumber('id');
    Route::post('/users/{userId}/roles', [AdminController::class, 'roles'])->whereNumber('userId');

    Route::get('/audit-log', [AdminController::class, 'auditLog']);
});

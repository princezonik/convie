<?php

use App\Http\Controllers\FakeGatewayController;
use App\Http\Controllers\InternalPaymentController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/webhooks/{gateway}', [PaymentController::class, 'webhook']);
Route::get('/payments/fake/{reference}', [FakeGatewayController::class, 'show']);
Route::post('/payments/fake/{reference}', [FakeGatewayController::class, 'submit']);

Route::get('/payments/{reference}', [PaymentController::class, 'show'])->middleware('auth.service');

Route::prefix('internal')->middleware('internal')->group(function () {
    Route::post('/payments', [InternalPaymentController::class, 'store']);
    Route::post('/payments/{reference}/refunds', [InternalPaymentController::class, 'refund']);
    Route::post('/transfers', [InternalPaymentController::class, 'transfer']);
});

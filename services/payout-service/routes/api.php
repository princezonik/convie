<?php

use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InternalPayoutController;
use App\Http\Controllers\VendorPayoutController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth.service')->group(function () {
    Route::prefix('payouts')->middleware('role:vendor_owner')->group(function () {
        Route::get('/balance', [VendorPayoutController::class, 'balance']);
        Route::get('/statement', [VendorPayoutController::class, 'statement']);
        Route::get('/', [VendorPayoutController::class, 'index']);
    });

    Route::prefix('finance')->middleware('role:finance,admin')->group(function () {
        Route::get('/trial-balance', [FinanceController::class, 'trialBalance']);
        Route::get('/journal', [FinanceController::class, 'journal']);
        Route::post('/payout-runs', [FinanceController::class, 'runPayouts']);
    });
});

Route::prefix('internal/payouts')->middleware('internal')->group(function () {
    Route::post('/vendors/{vendorId}/hold', [InternalPayoutController::class, 'hold'])->whereNumber('vendorId');
    Route::delete('/vendors/{vendorId}/hold', [InternalPayoutController::class, 'release'])->whereNumber('vendorId');
});

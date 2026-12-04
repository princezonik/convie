<?php

use App\Http\Controllers\InternalVendorController;
use App\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth.service')->group(function () {
    Route::post('/vendors', [VendorController::class, 'store']);
    Route::get('/vendors/me', [VendorController::class, 'me']);
    Route::patch('/vendors/me', [VendorController::class, 'update']);
});

Route::get('/vendors/{slug}', [VendorController::class, 'show']);

Route::prefix('internal/vendors')->middleware('internal')->group(function () {
    Route::get('/', [InternalVendorController::class, 'index']);
    Route::get('/{vendor}', [InternalVendorController::class, 'show'])->whereNumber('vendor');
    Route::get('/{vendor}/payout-destination', [InternalVendorController::class, 'payoutDestination'])->whereNumber('vendor');
    Route::post('/{vendor}/{action}', [InternalVendorController::class, 'transition'])
        ->whereNumber('vendor')->whereIn('action', ['approve', 'reject', 'suspend', 'reinstate']);
});

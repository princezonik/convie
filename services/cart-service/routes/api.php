<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\InternalCartController;
use Illuminate\Support\Facades\Route;

Route::prefix('cart')->middleware('auth.service')->group(function () {
    Route::get('/', [CartController::class, 'show']);
    Route::delete('/', [CartController::class, 'clear']);
    Route::post('/items', [CartController::class, 'add']);
    Route::patch('/items/{id}', [CartController::class, 'update'])->whereNumber('id');
    Route::delete('/items/{id}', [CartController::class, 'remove'])->whereNumber('id');
});

Route::get('/internal/cart/{userId}', [InternalCartController::class, 'show'])->middleware('internal')->whereNumber('userId');

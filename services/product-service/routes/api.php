<?php

use App\Http\Controllers\InternalProductController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/products/health', fn () => response()->json(['service' => 'product-service', 'status' => 'ok']));

Route::middleware(['auth.service', 'role:vendor_owner'])->group(function () {
    Route::get('/products/mine', [ProductController::class, 'mine']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::match(['put', 'patch'], '/products/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
});

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/categories', [ProductController::class, 'categories']);
Route::get('/products/{id}', [ProductController::class, 'show'])->whereNumber('id');

Route::prefix('internal/products')->middleware('internal')->group(function () {
    Route::get('/', [InternalProductController::class, 'index']);
    Route::post('/lookup', [InternalProductController::class, 'lookup']);
    Route::post('/reserve', [InternalProductController::class, 'reserve']);
    Route::post('/release', [InternalProductController::class, 'release']);
    Route::post('/{id}/moderate', [InternalProductController::class, 'moderate'])->whereNumber('id');
});

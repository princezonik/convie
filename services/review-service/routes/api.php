<?php

use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/reviews', [ReviewController::class, 'index']);

Route::middleware('auth.service')->group(function () {
    Route::get('/reviews/eligible', [ReviewController::class, 'eligible']);
    Route::post('/reviews', [ReviewController::class, 'store']);
});

Route::post('/internal/reviews/{id}/hide', [ReviewController::class, 'hide'])->middleware('internal')->whereNumber('id');

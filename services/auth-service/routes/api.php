<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InternalAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    // Brute-force protection: per IP, per minute
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-forgot');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:email-verify');
        Route::post('/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:email-resend');
    });
});

Route::prefix('internal/auth')->middleware('internal')->group(function () {
    Route::get('/validate', [InternalAuthController::class, 'validateToken'])->middleware('auth:sanctum');
    Route::get('/users/{user}', [InternalAuthController::class, 'show']);
    Route::post('/users/{user}/roles', [InternalAuthController::class, 'roles']);
});

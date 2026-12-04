<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('notifications')->middleware('auth.service')->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::post('/read-all', [NotificationController::class, 'readAll']);
    Route::post('/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
});

Route::post('/internal/notifications/send', [NotificationController::class, 'send'])->middleware('internal');

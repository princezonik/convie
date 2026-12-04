<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => config('platform.service'), 'status' => 'ok']));

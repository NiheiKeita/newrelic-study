<?php

use Illuminate\Support\Facades\Route;

// API 専用アプリのため、トップページでは API の案内だけを返す
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'health' => url('/up'),
    'endpoints' => [
        'GET /api/categories',
        'GET /api/products',
        'GET /api/products/{product}',
        'GET /api/orders',
        'GET /api/orders/{order}',
        'POST /api/orders',
    ],
]));

<?php

use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'app' => config('app.name'),
        'cache_store' => config('cache.default'),
        'endpoints' => [
            'GET /products/featured',
            'GET /products/{id}',
        ],
    ]);
});

// Keep the static route above the wildcard route.
Route::get('/products/featured', [ProductController::class, 'featured']);

Route::get('/products/{id}', [ProductController::class, 'show'])
    ->whereNumber('id');

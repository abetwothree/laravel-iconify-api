<?php

declare(strict_types=1);

use AbeTwoThree\LaravelIconifyApi\Facades\LaravelIconifyApi;
use AbeTwoThree\LaravelIconifyApi\Http\Controllers\IconifyCollectionsController;
use AbeTwoThree\LaravelIconifyApi\Http\Controllers\IconifyIconsController;
use Illuminate\Support\Facades\Route;

$routes = Route::prefix(LaravelIconifyApi::path());

// A null domain must match any host, so the attribute is only set when configured.
$domain = LaravelIconifyApi::domain();

if ($domain !== null) {
    $routes->domain($domain);
}

$routes
    ->middleware(config()->array('iconify-api.api_middleware', []))
    ->group(function (): void {
        Route::get('/{set}/icons.json', [IconifyIconsController::class, 'show'])
            ->name('iconify-api.set-icons-json.show');
        Route::get('/{set}.json', [IconifyIconsController::class, 'show'])
            ->name('iconify-api.set-json.show');
        Route::get('/collections', [IconifyCollectionsController::class, 'index'])
            ->name('iconify-api.collections.index');
        Route::get('/collection', [IconifyCollectionsController::class, 'show'])
            ->name('iconify-api.collections.show');
    });

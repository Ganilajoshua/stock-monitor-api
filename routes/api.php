<?php

use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\GraphController;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\TradeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/dashboard', DashboardController::class);
    Route::get('/markets', [MarketController::class, 'index']);
    Route::get('/portfolios/{portfolio}/history', [GraphController::class, 'history']);
    Route::get('/portfolios/{portfolio}/allocation', [GraphController::class, 'allocation']);
    Route::get('/instruments/{symbol}/history', [GraphController::class, 'instrumentHistory']);
    Route::post('/trades', [TradeController::class, 'store']);
});
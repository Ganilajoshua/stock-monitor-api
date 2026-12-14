<?php

use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\TradeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/dashboard', DashboardController::class);
    Route::get('/markets', [MarketController::class, 'index']);
    Route::post('/trades', [TradeController::class, 'store']);
});
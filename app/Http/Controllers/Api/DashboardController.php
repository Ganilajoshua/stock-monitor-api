<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Portfolio;
use App\Services\PortfolioCalculator;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(PortfolioCalculator $calculator): JsonResponse
    {
        $portfolio = Portfolio::query()->orderBy('id')->firstOrFail();

        return response()->json($calculator->summarize($portfolio));
    }
}
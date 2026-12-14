<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Market;
use Illuminate\Http\JsonResponse;

class MarketController extends Controller
{
    public function index(): JsonResponse
    {
        $markets = Market::query()
            ->where('is_active', true)
            ->with(['instruments' => fn ($query) => $query->where('is_active', true)->with('latestPriceObservation')])
            ->orderBy('name')
            ->get()
            ->map(fn (Market $market): array => [
                'code' => $market->code,
                'name' => $market->name,
                'country_code' => $market->country_code,
                'timezone' => $market->timezone,
                'currency' => $market->currency_code,
                'instruments' => $market->instruments->map(fn ($instrument): array => [
                    'id' => $instrument->id,
                    'symbol' => $instrument->symbol,
                    'name' => $instrument->name,
                    'asset_type' => $instrument->asset_type,
                    'currency' => $instrument->quote_currency,
                    'sector' => $instrument->sector,
                    'last_price' => $instrument->latestPriceObservation?->price,
                    'price_provider' => $instrument->latestPriceObservation?->provider,
                    'price_observed_at' => $instrument->latestPriceObservation?->observed_at?->toISOString(),
                ])->values(),
            ]);

        return response()->json(['data' => $markets]);
    }
}
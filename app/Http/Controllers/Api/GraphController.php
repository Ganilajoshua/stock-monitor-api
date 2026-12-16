<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Instrument;
use App\Models\Portfolio;
use App\Models\PriceObservation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class GraphController extends Controller
{
    public function allocation(): JsonResponse
    {
        $portfolio = Portfolio::query()->orderBy('id')->firstOrFail();
        $portfolio->load('trades.instrument.market', 'trades.instrument.latestPriceObservation');

        $totals = [];
        $positions = [];

        foreach ($portfolio->trades as $trade) {
            $instrumentId = $trade->instrument_id;
            $positions[$instrumentId] ??= ['instrument' => $trade->instrument, 'quantity' => '0'];
            $quantity = BigDecimal::of($positions[$instrumentId]['quantity']);
            $tradeQuantity = BigDecimal::of((string) $trade->quantity);

            $positions[$instrumentId]['quantity'] = (string) ($trade->side === 'BUY'
                ? $quantity->plus($tradeQuantity)
                : $quantity->minus($tradeQuantity));
        }

        foreach ($positions as $position) {
            $quantity = BigDecimal::of((string) $position['quantity']);
            if (! $quantity->isGreaterThan(BigDecimal::zero())) {
                continue;
            }

            $instrument = $position['instrument'];
            $price = BigDecimal::of((string) ($instrument->latestPriceObservation?->price ?? '0'));
            $marketValue = $quantity->multipliedBy($price);
            $sector = $instrument->sector ?: 'Other';
            $totals[$sector] = ($totals[$sector] ?? BigDecimal::zero())->plus($marketValue);
        }

        $holdingsValue = array_reduce(
            $totals,
            fn (BigDecimal $sum, BigDecimal $value): BigDecimal => $sum->plus($value),
            BigDecimal::zero(),
        );

        $items = collect($totals)->map(function (BigDecimal $value, string $sector) use ($holdingsValue): array {
            $percentage = $holdingsValue->isZero()
                ? BigDecimal::zero()
                : $value->dividedBy($holdingsValue, 4, RoundingMode::HalfUp)->multipliedBy(100);

            return [
                'label' => $sector,
                'value' => (string) $value->toScale(2, RoundingMode::HalfUp),
                'percentage' => (string) $percentage->toScale(2, RoundingMode::HalfUp),
            ];
        })->sortByDesc('value')->values();

        return response()->json([
            'portfolio_id' => $portfolio->id,
            'currency' => $portfolio->base_currency,
            'holdings_value' => (string) $holdingsValue->toScale(2, RoundingMode::HalfUp),
            'items' => $items,
            'data_status' => 'sample',
            'data_notice' => 'Illustrative sector allocation based on the latest sample observations.',
        ]);
    }

    public function instrumentHistory(Request $request, string $symbol): JsonResponse
    {
        $instrument = Instrument::query()
            ->whereRaw('UPPER(symbol) = ?', [strtoupper($symbol)])
            ->with(['market', 'priceObservations' => fn ($query) => $query->orderBy('observed_at')])
            ->firstOrFail();

        $points = $instrument->priceObservations
            ->filter(fn (PriceObservation $observation): bool => $observation->observed_at->gte(now()->subDays(14)))
            ->map(fn (PriceObservation $observation): array => [
                'timestamp' => $observation->observed_at->toISOString(),
                'value' => (string) BigDecimal::of((string) $observation->price)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $range = strtoupper((string) $request->query('range', '1D'));
        if (! in_array($range, ['1D', '1W', '1M', '1Y'], true)) {
            $range = '1D';
        }

        $liveQuote = Http::timeout(5)
            ->withOptions(['verify' => false])
            ->get("https://phisix-api3.appspot.com/stocks/{$instrument->symbol}.json")
            ->json();

        $liveStock = collect($liveQuote['stocks'] ?? [])
            ->first(fn (array $stock): bool => strtoupper((string) ($stock['symbol'] ?? '')) === strtoupper($instrument->symbol));

        if ($liveStock && $range === '1D') {
            $latestPrice = (string) ($liveStock['price']['amount'] ?? '0');
            $percentChange = (string) ($liveStock['percentChange'] ?? '0');
            $volume = (string) ($liveStock['volume'] ?? '0');
            $asOf = (string) ($liveQuote['as_of'] ?? now()->toISOString());

            return response()->json([
                'instrument_id' => $instrument->id,
                'symbol' => $instrument->symbol,
                'name' => $instrument->name,
                'sector' => $instrument->sector,
                'currency' => $instrument->quote_currency,
                'exchange' => $instrument->market->code,
                'range' => 'TODAY',
                'interval' => 'snapshot',
                'data_status' => 'delayed',
                'provider' => 'phisix-api3',
                'latest_observed_at' => Carbon::parse($asOf)->toISOString(),
                'latest_price' => (string) BigDecimal::of($latestPrice)->toScale(2, RoundingMode::HalfUp),
                'change' => (string) BigDecimal::of($percentChange)->toScale(2, RoundingMode::HalfUp),
                'percent_change' => (string) BigDecimal::of($percentChange)->toScale(2, RoundingMode::HalfUp),
                'volume' => $volume,
                'points' => [[
                    'timestamp' => Carbon::parse($asOf)->toISOString(),
                    'value' => (string) BigDecimal::of($latestPrice)->toScale(2, RoundingMode::HalfUp),
                ]],
                'data_notice' => 'Latest PSE snapshot from a public data source. It may be delayed and is not guaranteed for trading decisions.',
            ]);
        }

        $rangeDays = match ($range) {
            '1W' => 7,
            '1M' => 30,
            '1Y' => 365,
            default => 1,
        };

        $points = $instrument->priceObservations
            ->filter(fn (PriceObservation $observation): bool => $observation->observed_at->gte(now()->subDays($rangeDays)))
            ->map(fn (PriceObservation $observation): array => [
                'timestamp' => $observation->observed_at->toISOString(),
                'value' => (string) BigDecimal::of((string) $observation->price)->toScale(2, RoundingMode::HalfUp),
            ])
            ->values();

        $latest = $instrument->latestPriceObservation;
        $earliestValue = $points->first()['value'] ?? '0.00';
        $latestValue = $points->last()['value'] ?? (string) ($latest?->price ?? '0.00');

        $change = BigDecimal::of((string) $latestValue)
            ->minus((string) $earliestValue);

        return response()->json([
            'instrument_id' => $instrument->id,
            'symbol' => $instrument->symbol,
            'name' => $instrument->name,
            'sector' => $instrument->sector,
            'currency' => $instrument->quote_currency,
            'exchange' => $instrument->market->code,
            'range' => $range,
            'interval' => '1d',
            'data_status' => 'sample',
            'provider' => $latest?->provider,
            'latest_observed_at' => $latest?->observed_at?->toISOString(),
            'latest_price' => (string) BigDecimal::of((string) ($latest?->price ?? '0'))->toScale(2, RoundingMode::HalfUp),
            'change' => (string) $change->toScale(2, RoundingMode::HalfUp),
            'percent_change' => null,
            'volume' => null,
            'points' => $points,
            'data_notice' => 'Illustrative individual stock history based on sample observations. Not a live market feed.',
        ]);
    }

    public function history(): JsonResponse
    {
        $portfolio = Portfolio::query()->orderBy('id')->firstOrFail();
        $portfolio->load('trades.instrument.market', 'trades.instrument.priceObservations');

        $points = [];
        $today = now()->setTimezone('Asia/Manila')->startOfDay();

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $date = $today->copy()->subDays($daysAgo);
            $cash = BigDecimal::of((string) $portfolio->opening_cash);
            $holdingsValue = BigDecimal::zero();

            foreach ($this->positionsAt($portfolio, $date) as $position) {
                $instrument = $position['instrument'];
                $quantity = BigDecimal::of((string) $position['quantity']);
                if (! $quantity->isGreaterThan(BigDecimal::zero())) {
                    continue;
                }

                $observation = $instrument->priceObservations
                    ->filter(fn (PriceObservation $item): bool => $item->observed_at->lte($date->copy()->endOfDay()))
                    ->sortByDesc('observed_at')
                    ->first();

                $price = BigDecimal::of((string) ($observation?->price ?? '0'));
                $holdingsValue = $holdingsValue->plus($quantity->multipliedBy($price));

                if ($observation && $observation->provider === 'sample-fixture') {
                    continue;
                }
            }

            $tradedAtDate = $date->copy()->utc();
            foreach ($portfolio->trades as $trade) {
                if ($trade->traded_at->lte($tradedAtDate)) {
                    $gross = BigDecimal::of((string) $trade->quantity)->multipliedBy((string) $trade->price);
                    $cash = $trade->side === 'BUY'
                        ? $cash->minus($gross)->minus((string) $trade->fees)
                        : $cash->plus($gross)->minus((string) $trade->fees);
                }
            }

            $total = $holdingsValue->plus($cash);
            $points[] = [
                'timestamp' => $date->toISOString(),
                'value' => (string) $total->toScale(2, RoundingMode::HalfUp),
            ];
        }

        $latest = end($points);
        $earliest = reset($points);

        return response()->json([
            'portfolio_id' => $portfolio->id,
            'currency' => $portfolio->base_currency,
            'range' => '1M',
            'interval' => '1d',
            'data_status' => 'sample',
            'provider' => 'sample-fixture',
            'latest_observed_at' => $latest['timestamp'],
            'change' => $earliest['value'] === '0.00'
                ? '0.00'
                : (string) (BigDecimal::of((string) $latest['value'])->minus((string) $earliest['value']))
                    ->toScale(2, RoundingMode::HalfUp),
            'points' => $points,
            'data_notice' => 'Illustrative 30-day value trend based on sample observations and trades. Not a live market feed.',
        ]);
    }

    private function positionsAt(Portfolio $portfolio, Carbon $date): array
    {
        $positions = [];

        foreach ($portfolio->trades as $trade) {
            if ($trade->traded_at->gt($date->copy()->endOfDay()->utc())) {
                continue;
            }

            $instrumentId = $trade->instrument_id;
            $positions[$instrumentId] ??= ['instrument' => $trade->instrument, 'quantity' => '0'];
            $quantity = BigDecimal::of((string) $positions[$instrumentId]['quantity']);
            $tradeQuantity = BigDecimal::of((string) $trade->quantity);

            $positions[$instrumentId]['quantity'] = (string) ($trade->side === 'BUY'
                ? $quantity->plus($tradeQuantity)
                : $quantity->minus($tradeQuantity));
        }

        return $positions;
    }
}

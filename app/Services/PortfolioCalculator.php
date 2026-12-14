<?php

namespace App\Services;

use App\Models\Portfolio;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class PortfolioCalculator
{
    public function summarize(Portfolio $portfolio): array
    {
        $portfolio->loadMissing([
            'trades' => fn ($query) => $query->orderBy('traded_at')->orderBy('id'),
            'trades.instrument.market',
            'trades.instrument.latestPriceObservation',
        ]);

        $cash = BigDecimal::of((string) $portfolio->opening_cash);
        $positions = [];

        foreach ($portfolio->trades as $trade) {
            $instrumentId = $trade->instrument_id;
            $position = $positions[$instrumentId] ?? [
                'instrument' => $trade->instrument,
                'quantity' => BigDecimal::zero(),
                'cost_basis' => BigDecimal::zero(),
                'realized_gain' => BigDecimal::zero(),
            ];
            $quantity = BigDecimal::of((string) $trade->quantity);
            $price = BigDecimal::of((string) $trade->price);
            $fees = BigDecimal::of((string) $trade->fees);
            $gross = $quantity->multipliedBy($price);

            if ($trade->side === 'BUY') {
                $cash = $cash->minus($gross)->minus($fees);
                $position['quantity'] = $position['quantity']->plus($quantity);
                $position['cost_basis'] = $position['cost_basis']->plus($gross)->plus($fees);
            } else {
                $averageCost = $position['cost_basis']->dividedBy(
                    $position['quantity'],
                    8,
                    RoundingMode::HalfUp,
                );
                $allocatedCost = $averageCost->multipliedBy($quantity);
                $cash = $cash->plus($gross)->minus($fees);
                $position['realized_gain'] = $position['realized_gain']->plus($gross)->minus($fees)->minus($allocatedCost);
                $position['quantity'] = $position['quantity']->minus($quantity);
                $position['cost_basis'] = $position['cost_basis']->minus($allocatedCost);
            }

            $positions[$instrumentId] = $position;
        }

        $holdingsValue = BigDecimal::zero();
        $costBasis = BigDecimal::zero();
        $unrealizedGain = BigDecimal::zero();
        $realizedGain = BigDecimal::zero();
        $resultPositions = [];

        foreach ($positions as $position) {
            $quantity = $position['quantity'];
            $costBasis = $costBasis->plus($position['cost_basis']);
            $realizedGain = $realizedGain->plus($position['realized_gain']);

            if (! $quantity->isGreaterThan(BigDecimal::zero())) {
                continue;
            }

            $instrument = $position['instrument'];
            $latestPrice = $instrument->latestPriceObservation;
            $price = BigDecimal::of((string) ($latestPrice?->price ?? '0'));
            $marketValue = $quantity->multipliedBy($price);
            $gain = $marketValue->minus($position['cost_basis']);
            $averageCost = $position['cost_basis']->dividedBy($quantity, 8, RoundingMode::HalfUp);
            $holdingsValue = $holdingsValue->plus($marketValue);
            $unrealizedGain = $unrealizedGain->plus($gain);

            $resultPositions[] = [
                'instrument_id' => $instrument->id,
                'symbol' => $instrument->symbol,
                'name' => $instrument->name,
                'exchange' => $instrument->market->code,
                'market_name' => $instrument->market->name,
                'currency' => $instrument->quote_currency,
                'sector' => $instrument->sector,
                'quantity' => $this->decimal($quantity, 8),
                'average_cost' => $this->decimal($averageCost, 4),
                'last_price' => $this->decimal($price, 4),
                'market_value' => $this->decimal($marketValue),
                'unrealized_gain' => $this->decimal($gain),
                'price_provider' => $latestPrice?->provider,
                'price_observed_at' => $latestPrice?->observed_at?->toISOString(),
            ];
        }

        $totalValue = $cash->plus($holdingsValue);
        $returnPercent = $costBasis->isZero()
            ? BigDecimal::zero()
            : $unrealizedGain->dividedBy($costBasis, 6, RoundingMode::HalfUp)->multipliedBy(100);

        return [
            'portfolio' => [
                'id' => $portfolio->id,
                'name' => $portfolio->name,
                'base_currency' => $portfolio->base_currency,
                'cash_balance' => $this->decimal($cash),
                'holdings_value' => $this->decimal($holdingsValue),
                'total_value' => $this->decimal($totalValue),
                'cost_basis' => $this->decimal($costBasis),
                'unrealized_gain' => $this->decimal($unrealizedGain),
                'realized_gain' => $this->decimal($realizedGain),
                'return_percent' => $this->decimal($returnPercent, 2),
            ],
            'positions' => $resultPositions,
            'recent_trades' => $portfolio->trades->sortByDesc('traded_at')->take(5)->values()->map(fn ($trade): array => [
                'id' => $trade->id,
                'symbol' => $trade->instrument->symbol,
                'name' => $trade->instrument->name,
                'side' => $trade->side,
                'quantity' => $this->decimal(BigDecimal::of((string) $trade->quantity), 8),
                'price' => $this->decimal(BigDecimal::of((string) $trade->price), 4),
                'fees' => $this->decimal(BigDecimal::of((string) $trade->fees)),
                'traded_at' => $trade->traded_at->toISOString(),
                'source' => $trade->source,
            ])->all(),
            'data_notice' => 'Prices are illustrative sample data and are not a live market feed.',
        ];
    }

    private function decimal(BigDecimal $value, int $scale = 2): string
    {
        return (string) $value->toScale($scale, RoundingMode::HalfUp);
    }
}
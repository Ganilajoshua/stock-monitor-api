<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Instrument;
use App\Models\Portfolio;
use App\Services\PortfolioCalculator;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TradeController extends Controller
{
    public function store(Request $request, PortfolioCalculator $calculator): JsonResponse
    {
        $data = $request->validate([
            'portfolio_id' => ['required', 'integer', 'exists:portfolios,id'],
            'instrument_id' => ['required', 'integer', 'exists:instruments,id'],
            'side' => ['required', 'in:BUY,SELL'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,8'],
            'price' => ['required', 'numeric', 'gt:0', 'decimal:0,8'],
            'fees' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,8'],
            'traded_at' => ['required', 'date'],
        ]);
        $data['fees'] ??= '0';

        $trade = DB::transaction(function () use ($data, $calculator) {
            $portfolio = Portfolio::query()->lockForUpdate()->findOrFail($data['portfolio_id']);
            $instrument = Instrument::query()->findOrFail($data['instrument_id']);

            if ($portfolio->base_currency !== $instrument->quote_currency) {
                throw ValidationException::withMessages([
                    'instrument_id' => 'Currency conversion is not enabled for this prototype. Choose an instrument quoted in the portfolio currency.',
                ]);
            }

            if ($data['side'] === 'SELL') {
                $position = collect($calculator->summarize($portfolio)['positions'])
                    ->firstWhere('instrument_id', $instrument->id);
                $heldQuantity = BigDecimal::of($position['quantity'] ?? '0');

                if (BigDecimal::of((string) $data['quantity'])->isGreaterThan($heldQuantity)) {
                    throw ValidationException::withMessages([
                        'quantity' => 'The sell quantity is greater than the shares held.',
                    ]);
                }
            }

            return $portfolio->trades()->create([
                'instrument_id' => $instrument->id,
                'side' => $data['side'],
                'quantity' => $data['quantity'],
                'price' => $data['price'],
                'fees' => $data['fees'],
                'traded_at' => $data['traded_at'],
                'source' => 'manual',
            ])->load('instrument.market');
        });

        return response()->json([
            'data' => [
                'id' => $trade->id,
                'portfolio_id' => $trade->portfolio_id,
                'instrument_id' => $trade->instrument_id,
                'symbol' => $trade->instrument->symbol,
                'side' => $trade->side,
                'quantity' => $trade->quantity,
                'price' => $trade->price,
                'fees' => $trade->fees,
                'traded_at' => $trade->traded_at->toISOString(),
                'source' => $trade->source,
            ],
        ], 201);
    }
}
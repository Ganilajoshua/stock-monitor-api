<?php

namespace Database\Seeders;

use App\Models\Instrument;
use App\Models\Market;
use App\Models\Portfolio;
use App\Models\PriceObservation;
use App\Models\Trade;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class PortfolioDemoSeeder extends Seeder
{
    public function run(): void
    {
        $pse = Market::query()->updateOrCreate(['code' => 'PSE'], [
            'name' => 'Philippine Stock Exchange',
            'country_code' => 'PH',
            'timezone' => 'Asia/Manila',
            'currency_code' => 'PHP',
            'is_active' => true,
        ]);

        $nyse = Market::query()->updateOrCreate(['code' => 'NYSE'], [
            'name' => 'New York Stock Exchange',
            'country_code' => 'US',
            'timezone' => 'America/New_York',
            'currency_code' => 'USD',
            'is_active' => true,
        ]);

        $instruments = collect([
            ['market' => $pse, 'symbol' => 'BDO', 'name' => 'BDO Unibank, Inc.', 'sector' => 'Financials', 'price' => '151.20'],
            ['market' => $pse, 'symbol' => 'SMPH', 'name' => 'SM Prime Holdings, Inc.', 'sector' => 'Property', 'price' => '31.70'],
            ['market' => $pse, 'symbol' => 'JFC', 'name' => 'Jollibee Foods Corporation', 'sector' => 'Consumer', 'price' => '252.40'],
            ['market' => $pse, 'symbol' => 'AC', 'name' => 'Ayala Corporation', 'sector' => 'Conglomerates', 'price' => '572.00'],
            ['market' => $pse, 'symbol' => 'ALI', 'name' => 'Ayala Land, Inc.', 'sector' => 'Property', 'price' => '27.15'],
            ['market' => $pse, 'symbol' => 'GLO', 'name' => 'Globe Telecom, Inc.', 'sector' => 'Telecommunications', 'price' => '2184.00'],
            ['market' => $pse, 'symbol' => 'URC', 'name' => 'Universal Robina Corporation', 'sector' => 'Consumer', 'price' => '91.80'],
            ['market' => $nyse, 'symbol' => 'MSFT', 'name' => 'Microsoft Corporation', 'sector' => 'Technology', 'price' => null],
        ])->map(function (array $entry): Instrument {
            $instrument = Instrument::query()->updateOrCreate(
                ['market_id' => $entry['market']->id, 'symbol' => $entry['symbol']],
                [
                    'name' => $entry['name'],
                    'asset_type' => 'EQUITY',
                    'quote_currency' => $entry['market']->currency_code,
                    'sector' => $entry['sector'],
                    'is_active' => true,
                ],
            );

            if ($entry['price'] !== null) {
                $latestPrice = (float) $entry['price'];

                for ($daysAgo = 364; $daysAgo >= 0; $daysAgo--) {
                    $progress = (364 - $daysAgo) / 364;
                    $trend = $latestPrice * (0.94 + (0.06 * $progress));
                    $samplePrice = number_format($trend, 2, '.', '');
                    $observedAt = now()->setTimezone('Asia/Manila')->startOfDay()->subDays($daysAgo);

                    PriceObservation::query()->updateOrCreate([
                        'instrument_id' => $instrument->id,
                        'provider' => 'sample-fixture',
                        'observed_at' => $observedAt,
                    ], [
                        'price' => $samplePrice,
                        'currency' => $entry['market']->currency_code,
                    ]);
                }
            }

            return $instrument;
        })->keyBy('symbol');

        $user = User::query()->firstOrCreate([
            'email' => 'demo@example.test',
        ], [
            'name' => 'Demo Investor',
            'password' => 'sample-password-not-for-production',
        ]);

        $portfolio = Portfolio::query()->firstOrCreate([
            'user_id' => $user->id,
            'name' => 'PSE Sample Portfolio',
        ], [
            'base_currency' => 'PHP',
            'opening_cash' => '1200000.00000000',
        ]);

        $sampleTrades = [
            ['symbol' => 'BDO', 'quantity' => '1200', 'price' => '132.40', 'date' => '2026-12-08 10:30:00'],
            ['symbol' => 'SMPH', 'quantity' => '3800', 'price' => '29.80', 'date' => '2026-12-09 11:15:00'],
            ['symbol' => 'JFC', 'quantity' => '600', 'price' => '228.50', 'date' => '2026-12-10 09:45:00'],
            ['symbol' => 'AC', 'quantity' => '950', 'price' => '548.00', 'date' => '2026-12-11 13:20:00'],
        ];

        foreach ($sampleTrades as $sampleTrade) {
            $instrument = $instruments->get($sampleTrade['symbol']);
            $tradedAt = Carbon::parse($sampleTrade['date'], 'Asia/Manila')->utc();

            Trade::query()->firstOrCreate([
                'portfolio_id' => $portfolio->id,
                'instrument_id' => $instrument->id,
                'source' => 'sample-fixture',
                'traded_at' => $tradedAt,
            ], [
                'side' => 'BUY',
                'quantity' => $sampleTrade['quantity'],
                'price' => $sampleTrade['price'],
                'fees' => '0',
            ]);
        }
    }
}
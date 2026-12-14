<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortfolioApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_the_seeded_php_portfolio_and_sample_price_provenance(): void
    {
        $this->seed();

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('portfolio.base_currency', 'PHP')
            ->assertJsonPath('portfolio.name', 'PSE Sample Portfolio')
            ->assertJsonPath('positions.0.symbol', 'BDO')
            ->assertJsonPath('positions.0.price_provider', 'sample-fixture')
            ->assertJsonCount(4, 'positions');
    }

    public function test_sell_trade_cannot_exceed_the_current_position(): void
    {
        $this->seed();

        $portfolio = \App\Models\Portfolio::query()->firstOrFail();
        $instrument = \App\Models\Instrument::query()->where('symbol', 'BDO')->firstOrFail();

        $this->postJson('/api/v1/trades', [
            'portfolio_id' => $portfolio->id,
            'instrument_id' => $instrument->id,
            'side' => 'SELL',
            'quantity' => '1201',
            'price' => '151.20',
            'fees' => '0',
            'traded_at' => '2026-12-14T02:00:00Z',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');
    }

    public function test_trade_endpoint_records_a_valid_buy(): void
    {
        $this->seed();

        $portfolio = \App\Models\Portfolio::query()->firstOrFail();
        $instrument = \App\Models\Instrument::query()->where('symbol', 'BDO')->firstOrFail();

        $this->postJson('/api/v1/trades', [
            'portfolio_id' => $portfolio->id,
            'instrument_id' => $instrument->id,
            'side' => 'BUY',
            'quantity' => '25',
            'price' => '150.25',
            'fees' => '5',
            'traded_at' => '2026-12-14T02:00:00Z',
        ])->assertCreated()
            ->assertJsonPath('data.symbol', 'BDO')
            ->assertJsonPath('data.side', 'BUY')
            ->assertJsonPath('data.source', 'manual');
    }
}
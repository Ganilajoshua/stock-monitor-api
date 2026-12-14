<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trade extends Model
{
    protected $fillable = [
        'portfolio_id', 'instrument_id', 'side', 'quantity', 'price', 'fees', 'traded_at', 'source',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:8',
            'price' => 'decimal:8',
            'fees' => 'decimal:8',
            'traded_at' => 'datetime',
        ];
    }

    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(Portfolio::class);
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }
}
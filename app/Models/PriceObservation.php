<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceObservation extends Model
{
    protected $fillable = ['instrument_id', 'price', 'currency', 'provider', 'observed_at'];

    protected function casts(): array
    {
        return ['price' => 'decimal:8', 'observed_at' => 'datetime'];
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }
}
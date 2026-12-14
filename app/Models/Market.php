<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Market extends Model
{
    protected $fillable = ['code', 'name', 'country_code', 'timezone', 'currency_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function instruments(): HasMany
    {
        return $this->hasMany(Instrument::class);
    }
}
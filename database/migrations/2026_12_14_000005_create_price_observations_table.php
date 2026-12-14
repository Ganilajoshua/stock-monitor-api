<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instrument_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 24, 8);
            $table->char('currency', 3);
            $table->string('provider', 80);
            $table->timestamp('observed_at');
            $table->timestamps();
            $table->index(['instrument_id', 'observed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_observations');
    }
};
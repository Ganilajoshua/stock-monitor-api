<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instruments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('market_id')->constrained()->cascadeOnDelete();
            $table->string('symbol', 24);
            $table->string('name');
            $table->string('asset_type', 24)->default('EQUITY');
            $table->char('quote_currency', 3);
            $table->string('sector')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['market_id', 'symbol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instruments');
    }
};
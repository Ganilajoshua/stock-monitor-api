<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portfolio_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instrument_id')->constrained()->restrictOnDelete();
            $table->string('side', 4);
            $table->decimal('quantity', 24, 8);
            $table->decimal('price', 24, 8);
            $table->decimal('fees', 24, 8)->default(0);
            $table->timestamp('traded_at');
            $table->string('source', 32)->default('manual');
            $table->timestamps();
            $table->index(['portfolio_id', 'traded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
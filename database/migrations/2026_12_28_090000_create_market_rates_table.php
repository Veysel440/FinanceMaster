<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Altın, dolar ve euronun son fiyatı (ADR 0034). Sembol başına tek satır:
 * tablo büyümez. Fiyatlar TL'nin on binde biri, değişim yüzdenin yüzde biri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_rates', function (Blueprint $table) {
            $table->string('symbol', 8)->primary();
            $table->unsignedBigInteger('buy');
            $table->unsignedBigInteger('sell');
            $table->integer('change')->nullable();
            $table->string('source', 16);
            $table->dateTime('quoted_at');
            $table->dateTime('fetched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_rates');
    }
};

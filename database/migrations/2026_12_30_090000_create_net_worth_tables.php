<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Net varlık (ADR 0036). Hesap bakiyelerinin geçmişi hareketlerden çıkar ve
 * saklanmaz; burada yalnızca hesaplarda görünmeyen varlık ve borçların
 * (ev, araç, kredi…) elle girilen değerleri ile günün son kuru durur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('net_worth_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('kind', 20);
            $table->char('currency', 3);
            $table->date('closed_on')->nullable();
            $table->timestamps();
        });

        Schema::create('net_worth_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('net_worth_item_id')->constrained()->cascadeOnDelete();
            $table->date('valued_on');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['net_worth_item_id', 'valued_on']);
        });

        // Günün son alış fiyatı, TL'nin on binde biri. Sembol başına yılda en çok 366 satır.
        Schema::create('market_rate_days', function (Blueprint $table) {
            $table->string('symbol', 8);
            $table->date('day');
            $table->unsignedBigInteger('buy');
            $table->primary(['symbol', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_rate_days');
        Schema::dropIfExists('net_worth_values');
        Schema::dropIfExists('net_worth_items');
    }
};

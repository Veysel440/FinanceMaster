<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** İzlenen borçtan çıkış planı (ADR 0084): kullanıcı başına bir plan. Durum her istekte gerçek borçtan hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_payoff_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('monthly_minor');
            $table->string('sort', 10);
            $table->json('rates');
            $table->json('card_ids');
            $table->date('start_month');
            $table->json('balances');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_payoff_plans');
    }
};

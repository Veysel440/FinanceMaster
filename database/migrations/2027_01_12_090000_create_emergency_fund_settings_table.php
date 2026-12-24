<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Acil durum fonu tercihleri (ADR 0060); fonun tutarı ve hedefi her istekte hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_fund_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->unsignedTinyInteger('target_months')->default(6);
            $table->unsignedBigInteger('expense_minor')->nullable();
            $table->unsignedBigInteger('monthly_minor')->nullable();
            $table->unsignedBigInteger('extra_minor')->nullable();
            $table->json('assets')->nullable();
            $table->foreignId('goal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_fund_settings');
    }
};

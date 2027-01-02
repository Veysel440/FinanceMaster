<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hesaplanan maaşın bağlı olduğu düzenli gelir (ADR 0101). Tutar saklanmaz: kuraldan okunur ya da hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_rule_id')->unique()->constrained()->cascadeOnDelete();
            // Ödeme önceki ayın maaşı mı (ayın başında yatan maaş).
            $table->boolean('previous_month')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_links');
    }
};

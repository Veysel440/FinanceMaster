<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finansal sağlık puanının aylık kaydı (ADR 0061). Geçmiş puan sonradan
 * hesaplanamaz (bütçe, tercih ve sınıflar değişir); bu yüzden o gün yazılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_health_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->date('month');
            $table->unsignedSmallInteger('version');
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedTinyInteger('coverage');
            $table->json('components');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'currency', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_health_snapshots');
    }
};

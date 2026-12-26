<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kullanıcının hisseye yazdığı fiyat seviyeleri (ADR 0080). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            // Yazıldığı gün: sonraki bölünmeler seviyeyi de böler.
            $table->date('set_on');
            // TL'nin on binde biri; yazılmayan seviye boştur.
            $table->unsignedBigInteger('target')->nullable();
            $table->unsignedBigInteger('resistance')->nullable();
            $table->unsignedBigInteger('support')->nullable();
            $table->unsignedBigInteger('stop_loss')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'stock_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_levels');
    }
};

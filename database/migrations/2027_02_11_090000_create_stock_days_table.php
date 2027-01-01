<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Borsa günleri (ADR 0098): kullanıcının yazdığı şirket, tür ve gün. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('name', 60);
            $table->date('on_date');
            $table->timestamps();
            $table->index(['user_id', 'on_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_days');
    }
};

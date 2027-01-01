<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hisse takip listesi (ADR 0097): yalnızca hangi hisse ve kullanıcının notu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_watches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'stock_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_watches');
    }
};

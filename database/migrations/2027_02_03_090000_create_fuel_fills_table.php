<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Yakıt giderinin litresi ve kilometresi (ADR 0090). Gün ve tutar burada tutulmaz, giderin kendisinden okunur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_fills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            // Gider silinince yakıt kaydının günü ve tutarı kalmaz; o da silinir.
            $table->foreignId('transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('odometer_km');
            $table->unsignedInteger('centilitres');
            $table->boolean('is_full');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_fills');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vadeli hesaplar (ADR 0095). Getiri saklanmaz, hesaplanır; oranlar yüzdenin yüzde biridir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bank', 60);
            $table->char('currency', 3);
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedSmallInteger('rate');
            // Boşsa yasal oran kullanılır.
            $table->unsignedSmallInteger('tax_rate')->nullable();
            $table->date('opened_on');
            $table->date('matures_on');
            // İkisi birlikte dolar: kapandığı ya da yenilendiği gün ve o gün ele geçen toplam.
            $table->date('closed_on')->nullable();
            $table->unsignedBigInteger('received_minor')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_deposits');
    }
};

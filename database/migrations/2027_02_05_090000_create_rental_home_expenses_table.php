<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kiraya verilen evin beyanda indirilebilen giderleri (ADR 0092). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_home_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_home_id')->constrained()->cascadeOnDelete();
            // İşlem silinirse gider kalır: tutar kullanıcının onayladığı kopyadır.
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->date('spent_on');
            $table->unsignedBigInteger('amount_minor');
            $table->string('note', 120)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'spent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_home_expenses');
    }
};

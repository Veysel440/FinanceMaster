<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bireysel emeklilik sözleşmeleri (ADR 0102). Tutarlar TL'dir; hak ediş ve vergi saklanmaz, hesaplanır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pension_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('company', 60);
            $table->date('started_on');
            // Emekliliğe hak kazanılan gün; kullanıcı yazmadıysa boş.
            $table->date('retires_on')->nullable();
            $table->unsignedBigInteger('monthly_minor')->nullable();
            // Ödenen katkı payı ve bugünkü değeri; devlet katkısının yatan tutarı ve bugünkü değeri.
            $table->unsignedBigInteger('paid_minor');
            $table->unsignedBigInteger('savings_minor');
            $table->unsignedBigInteger('state_paid_minor');
            $table->unsignedBigInteger('state_value_minor');
            $table->date('valued_on');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pension_contracts');
    }
};

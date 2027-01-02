<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zekât takibi (ADR 0102). Tutarlar TL'dir; güncel hesap saklanmaz, kayıtlardan çıkar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zakat_settings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('started_on')->nullable();
            // Kalem → hesaba katılsın mı; yalnızca varsayılandan farklı seçimler.
            $table->json('choices');
            $table->timestamps();
        });

        // Günü gelince kesinleşen yıllar.
        Schema::create('zakat_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('due_on');
            $table->date('recorded_on');
            $table->unsignedBigInteger('nisab_minor');
            $table->unsignedBigInteger('assets_minor');
            $table->unsignedBigInteger('debts_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->unique(['user_id', 'due_on']);
        });

        Schema::create('zakat_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('paid_on');
            $table->unsignedBigInteger('amount_minor');
            $table->string('note', 120)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zakat_payments');
        Schema::dropIfExists('zakat_years');
        Schema::dropIfExists('zakat_settings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banka hesap mutabakatı (ADR 0037). Hareketlere işaret yazılmaz: tamamlanan
 * mutabakat, gün ve en büyük kayıt numaralarıyla hangi hareketleri kapsadığını
 * bilir. Kapsam dışı bırakılanlar (bankaya henüz yansımamış) ayrı tutulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->date('statement_on');
            // Uygulamadaki işaretle: kart borcu eksidir.
            $table->bigInteger('bank_balance_minor');
            $table->unsignedBigInteger('last_transaction_id')->default(0);
            $table->unsignedBigInteger('last_transfer_id')->default(0);
            $table->bigInteger('adjustment_minor')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'completed_at']);
        });

        Schema::create('reconciliation_pending', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_pending');
        Schema::dropIfExists('reconciliations');
    }
};

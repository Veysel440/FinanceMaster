<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bakiye (ADR 0002, 0022) hesap başına tarih koşullu SUM'dır. (hesap, tarih)
 * dizini satırları bulur ama tür ve tutar için her satırı tablodan okur.
 * Tür ve tutar dizine eklenince sorgu yalnızca dizinden yanıtlanır
 * (48 bin işlemde ölçüm: 174 ms → 58 ms). Ön ek aynı kaldığı için kart
 * dönemi ve tekrar denetimi sorguları bu dizini kullanmayı sürdürür.
 *
 * Yeni dizin önce eklenir: yabancı anahtar, ilk sütunu account_id olan bir
 * dizin olmadan bırakılamaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['account_id', 'date', 'type', 'amount_minor'], 'transactions_account_balance_index');
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_account_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['account_id', 'date'], 'transactions_account_date_index');
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_account_balance_index');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hesap + tarih aralığı sorguları için dizinler: kart ekstresi ve açık
 * dönem toplamları, karta gelen ödemeler, içe aktarmadaki tekrar denetimi.
 * Önceki tek sütunlu yabancı anahtar dizini yerine bileşik dizin kullanılır
 * (yabancı anahtar da ilk sütunu kullanabilir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['account_id', 'date'], 'transactions_account_date_index');
        });
        Schema::table('transfers', function (Blueprint $table) {
            $table->index(['to_account_id', 'date'], 'transfers_to_account_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_account_date_index');
        });
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropIndex('transfers_to_account_date_index');
        });
    }
};

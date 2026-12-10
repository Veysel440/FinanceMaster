<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşlemlerin (user_id, currency, date) dizini kapsayan dizine genişler:
 * (user_id, currency, date, type, category_id, amount_minor).
 *
 * Kişisel enflasyon (ADR 0028) bir kullanıcının 12 aylık gelir ve giderini
 * tür, kategori ve güne göre toplar. Eski dizin bu sütunları içermediği için
 * MySQL çok kayıtlı kullanıcıda tablonun tamamını tarıyordu. Kapsayan dizinde
 * sorgu yalnızca dizini, gruplama sırasıyla okur; tabloya hiç gitmez.
 *
 * Yeni dizin eskisiyle aynı sütunlarla başladığından eski dizini kullanan
 * sorgular (bakiye, rapor, bütçe) aynı ön ekle yeni dizini kullanır. Önce
 * yeni dizin eklenir, sonra eskisi kaldırılır: user_id yabancı anahtarı hiçbir
 * an dizinsiz kalmaz. MySQL 8'de dizin ekleme tabloyu kilitlemez (INPLACE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->index(['user_id', 'currency', 'date', 'type', 'category_id', 'amount_minor'], 'transactions_user_ledger_cover_index');
        });
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'currency', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->index(['user_id', 'currency', 'date']);
        });
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropIndex('transactions_user_ledger_cover_index');
        });
    }
};

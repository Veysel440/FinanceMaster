<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşlem defteri ve ana sayfadaki son işlemler "kullanıcının en yeni kayıtları"
 * sırasıyla okunur. Var olan dizinde user_id'den sonra currency geldiği için bu
 * sıra dizinden çıkmıyor, MySQL kullanıcının bütün işlemlerini sıralıyordu.
 * InnoDB ikincil dizine birincil anahtarı ekler: (user_id, date), sorgunun
 * `date desc, id desc` sırasını da karşılar ve sınırda durur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->index(['user_id', 'date'], 'transactions_user_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropIndex('transactions_user_date_index');
        });
    }
};

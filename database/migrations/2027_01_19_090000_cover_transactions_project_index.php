<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (project_id, date) dizini kapsayan dizine genişler: proje toplamı ve bütçe harcaması
 * yalnızca dizinden okunur. Önce yenisi eklenir: yabancı anahtar hiçbir an dizinsiz kalmaz.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->index(['project_id', 'date', 'currency', 'type', 'amount_minor'], 'transactions_project_cover_index'));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(['project_id', 'date']));
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->index(['project_id', 'date']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex('transactions_project_cover_index'));
    }
};

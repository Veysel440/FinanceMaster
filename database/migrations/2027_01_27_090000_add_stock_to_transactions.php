<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temettü (ADR 0081): hisseye bağlı gelir. Var olan kayıt değişmez.
 * Geri alınırsa gelirler durur, yalnızca hisseyle bağları kaybolur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_id')->nullable()->after('project_id');
            $table->index(['stock_id', 'user_id']);
            $table->foreign('stock_id')->references('id')->on('stocks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->dropForeign(['stock_id']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(['stock_id', 'user_id']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('stock_id'));
    }
};

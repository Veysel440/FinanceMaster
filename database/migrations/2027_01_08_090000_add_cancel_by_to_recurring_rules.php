<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** İptal için son gün: ücretsiz deneme bitişi ya da yenileme öncesi hatırlatma (ADR 0057). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->date('cancel_by')->nullable()->after('end_date');
        });
    }

    public function down(): void
    {
        Schema::table('recurring_rules', function (Blueprint $table) {
            $table->dropColumn('cancel_by');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Onaylanan son kira artışı (ADR 0088): hangi yenileme için ve önceki tutar neydi. Yeni tutar kuraldadır. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rents', function (Blueprint $table) {
            $table->date('raised_for')->nullable()->after('started_on');
            $table->unsignedBigInteger('raised_from_minor')->nullable()->after('raised_for');
        });
    }

    public function down(): void
    {
        Schema::table('rents', function (Blueprint $table) {
            $table->dropColumn(['raised_for', 'raised_from_minor']);
        });
    }
};

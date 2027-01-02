<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Verilen zekâtın, fitrenin ya da sadakanın hesaptaki gideri (ADR 0103). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('zakat_payment_id')->nullable()->unique()->after('term_deposit_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Gider tek başına da geçerlidir, kalır.
        DB::table('transactions')->where('source', 'zakat')->update(['source' => 'manual']);
        Schema::table('transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('zakat_payment_id'));
    }
};

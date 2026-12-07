<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hazır demo havuzu (ADR 0012): zamanlayıcı demo hesaplarını önceden
     * hazırlar, ziyaretçi bastığında biri ona verilir. Boş: havuzda bekliyor;
     * dolu: ziyaretçiye verildiği an (demo ömrü bundan sayılır).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('demo_claimed_at')->nullable()->after('is_demo');
            $table->index(['is_demo', 'demo_claimed_at']);
        });

        // Var olan demo hesapları zaten bir ziyaretçide: havuza düşmesinler.
        DB::table('users')->where('is_demo', true)->update(['demo_claimed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_demo', 'demo_claimed_at']);
            $table->dropColumn('demo_claimed_at');
        });
    }
};

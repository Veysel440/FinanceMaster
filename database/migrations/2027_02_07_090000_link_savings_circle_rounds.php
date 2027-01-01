<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Verilen ya da alınan dönemin hesaptaki veya portföydeki karşılığı (ADR 0094). En çok biri doludur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_circle_rounds', function (Blueprint $table) {
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('portfolio_trade_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $transfers = DB::table('savings_circle_rounds')->whereNotNull('transfer_id')->pluck('transfer_id')->all();
        Schema::table('savings_circle_rounds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_id');
            $table->dropConstrainedForeignId('portfolio_trade_id');
        });
        // Karşı ucu boş transfer, bağlı olduğu dönem olmadan anlamsızdır. Portföy kaydı tek başına da geçerlidir, kalır.
        foreach (array_chunk($transfers, 500) as $ids) {
            DB::table('transfers')->whereIn('id', $ids)->delete();
        }
    }
};

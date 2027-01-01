<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Vadeli hesabın hesaptaki karşılığı (ADR 0096): yatarken ve dönerken transfer, getirisi gelir işlemi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('term_deposits', function (Blueprint $table) {
            $table->foreignId('open_transfer_id')->nullable()->unique()->constrained('transfers')->restrictOnDelete();
            $table->foreignId('close_transfer_id')->nullable()->unique()->constrained('transfers')->restrictOnDelete();
        });
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('term_deposit_id')->nullable()->unique()->after('loan_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        $transfers = DB::table('term_deposits')->get(['open_transfer_id', 'close_transfer_id'])
            ->flatMap(fn (object $d) => [$d->open_transfer_id, $d->close_transfer_id])->filter()->all();
        // Getiri tek başına da geçerli bir gelirdir, kalır.
        DB::table('transactions')->where('source', 'deposit')->update(['source' => 'manual']);
        Schema::table('transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('term_deposit_id'));
        Schema::table('term_deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('open_transfer_id');
            $table->dropConstrainedForeignId('close_transfer_id');
        });
        // Karşı ucu boş transfer, vadeli hesap olmadan anlamsızdır.
        foreach (array_chunk($transfers, 500) as $ids) {
            DB::table('transfers')->whereIn('id', $ids)->delete();
        }
    }
};

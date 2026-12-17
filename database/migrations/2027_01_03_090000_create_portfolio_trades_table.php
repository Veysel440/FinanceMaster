<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Altın ve döviz portföyü (ADR 0040). Eldeki miktar, maliyet ve kâr saklanmaz;
 * alış ve satış kayıtlarından her açılışta hesaplanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Hesaba bağlı alış ve satışın karşı ucu bir hesap değil, portföydür: o uç boştur.
        Schema::table('transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('from_account_id')->nullable()->change();
            $table->unsignedBigInteger('to_account_id')->nullable()->change();
        });

        Schema::create('portfolio_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('symbol', 8);
            $table->string('side', 4);
            $table->date('traded_on');
            // Miktar birimin, fiyat TL'nin on binde biri cinsinden tam sayıdır.
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->string('note', 120)->nullable();
            // Bağlı transfer tek başına silinemez: portföy ile hesap ayrışmasın.
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();

            // Hesaplamanın okuma sırası: "buy" aynı gün "sell"den önce gelir.
            $table->index(['user_id', 'symbol', 'traded_on', 'side', 'id'], 'portfolio_trades_ledger');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_trades');
        // Portföy transferleri portföysüz anlamsızdır ve eski şemaya sığmaz.
        DB::table('transfers')->whereNull('from_account_id')->orWhereNull('to_account_id')->delete();
        Schema::table('transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('from_account_id')->nullable(false)->change();
            $table->unsignedBigInteger('to_account_id')->nullable(false)->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hisse portföyü (ADR 0078). Eldeki adet, maliyet, değer ve kâr saklanmaz; işlem,
 * bölünme ve yazılan fiyatlardan her açılışta hesaplanır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            // opening, buy, sell; bedelli için rights_buy ve rights_sell gelecek.
            $table->string('side', 12);
            $table->date('traded_on');
            // Adet lotun, fiyat TL'nin on binde biri cinsinden tam sayıdır.
            $table->unsignedBigInteger('quantity');
            // Açılışta boştur: o günün fiyatı stock_prices'tadır, maliyet ayrıca yazılır.
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedBigInteger('cost_minor')->nullable();
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->string('note', 120)->nullable();
            // Bağlı transfer tek başına silinemez: portföy ile hesap ayrışmasın.
            $table->foreignId('transfer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'stock_id', 'traded_on'], 'stock_trades_ledger');
        });

        Schema::create('stock_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            $table->date('split_on');
            // Oranlar on milyonda birdir. merge_ratio kalan pay (%80 azaltım → 0,2), bonus_ratio lot başına yeni lot.
            $table->unsignedBigInteger('merge_ratio')->nullable();
            $table->unsignedBigInteger('bonus_ratio')->nullable();
            // Bedelli sermaye artırımı; planın 3. aşamasına kadar boştur.
            $table->unsignedBigInteger('rights_ratio')->nullable();
            $table->unsignedBigInteger('rights_price')->nullable();
            $table->date('rights_until')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'stock_id', 'split_on']);
        });

        Schema::create('stock_prices', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_id')->constrained()->restrictOnDelete();
            $table->date('day');
            $table->unsignedBigInteger('price');

            // Gün başına son fiyat bu dizin atlanarak okunur.
            $table->primary(['user_id', 'stock_id', 'day']);
        });
    }

    public function down(): void
    {
        // Hisse transferleri kaydı olmadan sahipsiz kalırdı.
        $transfers = DB::table('stock_trades')->whereNotNull('transfer_id')->pluck('transfer_id');
        Schema::dropIfExists('stock_prices');
        Schema::dropIfExists('stock_events');
        Schema::dropIfExists('stock_trades');
        foreach ($transfers->chunk(1000) as $ids) {
            DB::table('transfers')->whereIn('id', $ids)->delete();
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ekstre ayarı geçerlilik tarihlidir (ADR 0073). accounts sütunları bugünkü
 * ayardır; card_cycles o ayarın hangi günden beri geçerli olduğunu tutar.
 *
 * Her kart bugünkü ayarıyla tek satır alır ve tatil kaydırması kapalıdır:
 * hiçbir ekstre ya da son ödeme günü değişmez.
 */
return new class extends Migration
{
    private const SETTINGS = "(statement_day IS NULL OR statement_day BETWEEN 1 AND 31) AND (payment_due_days IS NULL OR payment_due_days BETWEEN 1 AND 31) AND due_shift IN ('none', 'after')";

    public function up(): void
    {
        $broken = DB::table('accounts')->whereRaw('NOT (COALESCE(statement_day, 1) BETWEEN 1 AND 28 AND COALESCE(payment_due_days, 1) BETWEEN 1 AND 31)')->count();
        if ($broken > 0) {
            throw new RuntimeException("Göç durduruldu, hiçbir kayıt değişmedi: {$broken} hesabın kesim günü 1–28 ya da son ödeme süresi 1–31 dışında.");
        }

        // Önceki deneme yarıda kaldıysa ilk adımlar yapılmıştır.
        if (! Schema::hasColumn('accounts', 'due_shift')) {
            Schema::table('accounts', fn (Blueprint $table) => $table->string('due_shift', 8)->default('none')->after('payment_due_days'));
        }
        if (! Schema::hasColumn('installment_plans', 'anchor_day')) {
            // 31'inde kesilen kartta şubat taksiti 28'inde, mart taksiti yine 31'indedir. Eski planlarda boş: gün anchor_on'unkidir.
            Schema::table('installment_plans', fn (Blueprint $table) => $table->unsignedTinyInteger('anchor_day')->nullable()->after('anchor_on'));
        }
        Schema::dropIfExists('card_cycles');
        Schema::create('card_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->unsignedTinyInteger('statement_day');
            $table->unsignedTinyInteger('payment_due_days');
            $table->string('due_shift', 8)->default('none');
            $table->timestamps();
            $table->unique(['account_id', 'effective_from']);
        });
        DB::statement('ALTER TABLE card_cycles ADD CONSTRAINT card_cycles_settings CHECK ('.self::SETTINGS.')');
        DB::statement("INSERT INTO card_cycles (account_id, effective_from, statement_day, payment_due_days, due_shift, created_at, updated_at)
            SELECT id, DATE(COALESCE(created_at, '2000-01-01')), statement_day, COALESCE(payment_due_days, 10), 'none', NOW(), NOW()
            FROM accounts WHERE type = 'credit_card' AND statement_day IS NOT NULL");
        DB::statement('ALTER TABLE accounts ADD CONSTRAINT accounts_card_settings CHECK ('.self::SETTINGS.')');
    }

    public function down(): void
    {
        // Eski şema tek ayar bilir ve 28'den sonrasını kabul etmez.
        $lost = DB::table('card_cycles')->where('statement_day', '>', 28)->orWhere('due_shift', '<>', 'none')->count()
            + DB::table('card_cycles')->select('account_id')->groupBy('account_id')->havingRaw('COUNT(*) > 1')->get()->count();
        if ($lost > 0) {
            throw new RuntimeException("Geri alma durduruldu, hiçbir kayıt değişmedi: {$lost} kart ayarının eski şemada karşılığı yok (ayar geçmişi, 29–31 ya da tatil kaydırması).");
        }

        DB::statement('ALTER TABLE accounts DROP CONSTRAINT accounts_card_settings');
        Schema::dropIfExists('card_cycles');
        Schema::table('installment_plans', fn (Blueprint $table) => $table->dropColumn('anchor_day'));
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('due_shift'));
    }
};

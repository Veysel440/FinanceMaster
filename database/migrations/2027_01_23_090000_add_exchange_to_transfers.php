<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Döviz bozdurma (ADR 0076): transferde hesaba giren tutar ve birimi de saklanır.
 * Aynı birimdeki transferde ikisi çıkanla aynıdır; eski kayıtlar böyle doldurulur.
 *
 * Üretilmiş sütun kullanılmaz: MariaDB'nin döküm aracı MySQL'de onu da yazar ve
 * yedek geri yüklenemez.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Önceki deneme yarıda kaldıysa sütunlar vardır.
        if (! Schema::hasColumn('transfers', 'to_currency')) {
            DB::statement('ALTER TABLE transfers ADD COLUMN to_amount_minor BIGINT NULL AFTER currency, ADD COLUMN to_currency CHAR(3) NULL AFTER to_amount_minor');
        }
        DB::table('transfers')->whereNull('to_currency')->update(['to_amount_minor' => DB::raw('amount_minor'), 'to_currency' => DB::raw('currency')]);

        // Tek ALTER: ya hepsi olur ya hiçbiri. Alan hesabın birimi artık giren birimle eşleşir.
        DB::statement('ALTER TABLE transfers
            MODIFY to_amount_minor BIGINT NOT NULL,
            MODIFY to_currency CHAR(3) NOT NULL,
            DROP FOREIGN KEY transfers_to_account_currency_foreign,
            DROP INDEX transfers_to_account_currency_foreign,
            ADD CONSTRAINT transfers_exchange_valid CHECK ((to_currency = currency AND to_amount_minor = amount_minor)
                OR (to_currency <> currency AND to_amount_minor > 0 AND from_account_id IS NOT NULL AND to_account_id IS NOT NULL)),
            ADD CONSTRAINT transfers_received_currency_foreign FOREIGN KEY (to_account_id, to_currency)
                REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }

    public function down(): void
    {
        // Giren tutar başka yerde yazmaz; sütun silinirse bakiyeler bozulur.
        if (DB::table('transfers')->whereColumn('to_currency', '<>', 'currency')->exists()) {
            throw new RuntimeException('Döviz bozdurma kaydı var; giren tutarlar kaybolacağı için geri alma durduruldu.');
        }
        DB::statement('ALTER TABLE transfers
            DROP FOREIGN KEY transfers_received_currency_foreign,
            DROP INDEX transfers_received_currency_foreign,
            DROP CONSTRAINT transfers_exchange_valid,
            ADD CONSTRAINT transfers_to_account_currency_foreign FOREIGN KEY (to_account_id, currency)
                REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT');
        Schema::table('transfers', fn (Blueprint $table) => $table->dropColumn(['to_amount_minor', 'to_currency']));
    }
};

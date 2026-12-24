<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Döviz bozdurma (ADR 0076): farklı birimdeki iki hesap arasındaki transferde
 * hesaba giren tutar ve birimi de saklanır. Aynı birimdeki transferde ikisi boştur.
 *
 * received_*, giren tarafı tek adla okutan üretilmiş sütunlardır: boşsa çıkan
 * tutarın kendisi. Eski satırlar değişmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        // RTRIM: MariaDB, CHAR sütununu üretilmiş sütunda başka türlü kabul etmez.
        // Tek ALTER: ya hepsi olur ya hiçbiri. Alan hesabın birimi artık giren birimle eşleşir.
        DB::statement('ALTER TABLE transfers
            ADD COLUMN to_amount_minor BIGINT NULL AFTER currency,
            ADD COLUMN to_currency CHAR(3) NULL AFTER to_amount_minor,
            ADD COLUMN received_minor BIGINT GENERATED ALWAYS AS (COALESCE(to_amount_minor, amount_minor)) STORED AFTER to_currency,
            ADD COLUMN received_currency CHAR(3) GENERATED ALWAYS AS (COALESCE(RTRIM(to_currency), RTRIM(currency))) STORED AFTER received_minor,
            DROP FOREIGN KEY transfers_to_account_currency_foreign,
            DROP INDEX transfers_to_account_currency_foreign,
            ADD CONSTRAINT transfers_exchange_complete CHECK ((to_amount_minor IS NULL) = (to_currency IS NULL)),
            ADD CONSTRAINT transfers_exchange_valid CHECK (to_currency IS NULL
                OR (to_amount_minor > 0 AND to_currency <> currency AND from_account_id IS NOT NULL AND to_account_id IS NOT NULL)),
            ADD CONSTRAINT transfers_received_currency_foreign FOREIGN KEY (to_account_id, received_currency)
                REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }

    public function down(): void
    {
        // Giren tutar başka yerde yazmaz; sütun silinirse bakiyeler bozulur.
        if (DB::table('transfers')->whereNotNull('to_currency')->exists()) {
            throw new RuntimeException('Döviz bozdurma kaydı var; giren tutarlar kaybolacağı için geri alma durduruldu.');
        }
        DB::statement('ALTER TABLE transfers
            DROP FOREIGN KEY transfers_received_currency_foreign,
            DROP INDEX transfers_received_currency_foreign,
            DROP CONSTRAINT transfers_exchange_valid,
            DROP CONSTRAINT transfers_exchange_complete,
            DROP COLUMN received_currency,
            DROP COLUMN received_minor,
            DROP COLUMN to_currency,
            DROP COLUMN to_amount_minor,
            ADD CONSTRAINT transfers_to_account_currency_foreign FOREIGN KEY (to_account_id, currency)
                REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }
};

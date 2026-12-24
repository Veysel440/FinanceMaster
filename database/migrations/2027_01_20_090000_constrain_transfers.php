<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transferin tek satırda denetlenebilen kuralları veritabanındadır (ADR 0070):
 * tutar artı, en az bir uç dolu, uçlar farklı, para birimi hesabınki.
 *
 * Kayıt değiştirilmez. Kurala uymayan satır varsa göç hiçbir şey yapmadan durur;
 * satırlar `php artisan finance:ledger:check` ile listelenir ve elle incelenir.
 */
return new class extends Migration
{
    private const CHECKS = [
        'transfers_amount_positive' => 'amount_minor > 0',
        'transfers_has_account' => 'from_account_id IS NOT NULL OR to_account_id IS NOT NULL',
        'transfers_accounts_differ' => 'from_account_id IS NULL OR to_account_id IS NULL OR from_account_id <> to_account_id',
    ];

    private const KEYS = [
        'transfers_from_account_currency_foreign' => 'from_account_id',
        'transfers_to_account_currency_foreign' => 'to_account_id',
    ];

    /** Tek sütunlu yabancı anahtarın dizini; bileşik dizin onu karşılar. */
    private const OLD_INDEX = 'transfers_from_account_id_foreign';

    public function up(): void
    {
        $this->ensureClean();

        // Bileşik yabancı anahtarın hedefi. Önceki deneme yarıda kaldıysa vardır.
        if (! Schema::hasIndex('accounts', 'accounts_id_currency_unique')) {
            Schema::table('accounts', fn (Blueprint $table) => $table->unique(['id', 'currency'], 'accounts_id_currency_unique'));
        }

        // Tek ALTER: ya hepsi eklenir ya hiçbiri. Boş uç yabancı anahtarda denetlenmez.
        $parts = [];
        foreach (self::CHECKS as $name => $rule) {
            $parts[] = "ADD CONSTRAINT {$name} CHECK ({$rule})";
        }
        foreach (self::KEYS as $name => $column) {
            $parts[] = "ADD CONSTRAINT {$name} FOREIGN KEY ({$column}, currency) REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT";
        }
        DB::statement('ALTER TABLE transfers '.implode(', ', $parts));

        // Veritabanı bu dizini çoğunlukla kendiliğinden kaldırır; down() sonrası açıkça eklenmiş olabilir.
        if (Schema::hasIndex('transfers', self::OLD_INDEX)) {
            Schema::table('transfers', fn (Blueprint $table) => $table->dropIndex(self::OLD_INDEX));
        }
    }

    public function down(): void
    {
        // Bileşik dizin silinmeden önce tek sütunlu yabancı anahtarın dizini geri konur.
        if (! Schema::hasIndex('transfers', self::OLD_INDEX)) {
            Schema::table('transfers', fn (Blueprint $table) => $table->index('from_account_id', self::OLD_INDEX));
        }
        $parts = [];
        foreach (array_keys(self::KEYS) as $name) {
            $parts[] = "DROP FOREIGN KEY {$name}";
        }
        foreach (array_keys(self::CHECKS) as $name) {
            $parts[] = "DROP CONSTRAINT {$name}";
        }
        DB::statement('ALTER TABLE transfers '.implode(', ', $parts));

        // Yabancı anahtarın kendiliğinden açtığı dizinler onunla birlikte silinmez.
        foreach (array_keys(self::KEYS) as $name) {
            if (Schema::hasIndex('transfers', $name)) {
                Schema::table('transfers', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
        Schema::table('accounts', fn (Blueprint $table) => $table->dropUnique('accounts_id_currency_unique'));
    }

    private function ensureClean(): void
    {
        $broken = [];
        foreach (self::CHECKS as $name => $rule) {
            $broken[$name] = DB::table('transfers')->whereRaw("NOT ({$rule})")->count();
        }
        foreach (self::KEYS as $name => $column) {
            $broken[$name] = DB::table('transfers')->join('accounts', 'accounts.id', '=', "transfers.{$column}")->whereColumn('accounts.currency', '<>', 'transfers.currency')->count();
        }
        $broken = array_filter($broken);
        if ($broken !== []) {
            throw new RuntimeException('Kurala uymayan transfer var, göç durduruldu ve hiçbir kayıt değişmedi: '
                .implode(', ', array_map(fn (string $name, int $count) => "{$name}={$count}", array_keys($broken), $broken))
                .'. Satırları listelemek için: php artisan finance:ledger:check');
        }
    }
};

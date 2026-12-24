<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ters kayıt (ADR 0071): banka iptali asıl harcamayı silmez, ona bağlı eksi
 * tutarlı bir gider yazar. İşlemin ve bölme payının işaret kuralı ile işlemin para
 * biriminin hesabınki olması veritabanındadır (transferde olduğu gibi, ADR 0070).
 *
 * Var olan kayıt değiştirilmez. Kurala uymayan satır varsa göç hiçbir şey yapmadan
 * durur; satırlar `php artisan finance:ledger:check` ile listelenir ve elle incelenir.
 */
return new class extends Migration
{
    private const SIGN = "(reverses_transaction_id IS NULL AND amount_minor > 0) OR (reverses_transaction_id IS NOT NULL AND amount_minor < 0 AND type = 'expense')";

    public function up(): void
    {
        $broken = array_filter([
            'transactions_amount_sign' => DB::table('transactions')->where('amount_minor', '<=', 0)->count(),
            'transactions_account_currency_foreign' => DB::table('transactions')->join('accounts', 'accounts.id', '=', 'transactions.account_id')->whereColumn('accounts.currency', '<>', 'transactions.currency')->count(),
            'transaction_splits_amount_not_zero' => DB::table('transaction_splits')->where('amount_minor', 0)->count(),
        ]);
        if ($broken !== []) {
            throw new RuntimeException('Kurala uymayan işlem var, göç durduruldu ve hiçbir kayıt değişmedi: '
                .implode(', ', array_map(fn (string $name, int $count) => "{$name}={$count}", array_keys($broken), $broken))
                .'. Satırları listelemek için: php artisan finance:ledger:check');
        }

        // Önceki deneme yarıda kaldıysa ilk adım yapılmıştır.
        if (! Schema::hasColumn('transactions', 'reverses_transaction_id')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->unsignedBigInteger('reverses_transaction_id')->nullable()
                ->index('transactions_reverses_transaction_id_foreign'));
        }
        if (! $this->hasCheck('transaction_splits_amount_not_zero')) {
            DB::statement('ALTER TABLE transaction_splits ADD CONSTRAINT transaction_splits_amount_not_zero CHECK (amount_minor <> 0)');
        }
        DB::statement('ALTER TABLE transactions'
            .' ADD CONSTRAINT transactions_amount_sign CHECK ('.self::SIGN.'),'
            .' ADD CONSTRAINT transactions_reverses_transaction_id_foreign FOREIGN KEY (reverses_transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT ON UPDATE RESTRICT,'
            .' ADD CONSTRAINT transactions_account_currency_foreign FOREIGN KEY (account_id, currency) REFERENCES accounts (id, currency) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }

    public function down(): void
    {
        // Ters kayıt eski şemada anlatılamaz: sütun gidince eksi gider sahipsiz kalırdı.
        $count = DB::table('transactions')->whereNotNull('reverses_transaction_id')->count();
        if ($count > 0) {
            throw new RuntimeException("Geri alma durduruldu, hiçbir kayıt değişmedi: {$count} ters kayıt var ve eski şemada karşılığı yok.");
        }

        DB::statement('ALTER TABLE transactions DROP FOREIGN KEY transactions_reverses_transaction_id_foreign, DROP FOREIGN KEY transactions_account_currency_foreign, DROP CONSTRAINT transactions_amount_sign');
        // Yabancı anahtarın kendiliğinden açtığı dizin onunla birlikte silinmez.
        if (Schema::hasIndex('transactions', 'transactions_account_currency_foreign')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex('transactions_account_currency_foreign'));
        }
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_reverses_transaction_id_foreign');
            $table->dropColumn('reverses_transaction_id');
        });
        DB::statement('ALTER TABLE transaction_splits DROP CONSTRAINT transaction_splits_amount_not_zero');
    }

    private function hasCheck(string $name): bool
    {
        return DB::table('information_schema.table_constraints')->where('constraint_schema', DB::getDatabaseName())->where('constraint_name', $name)->exists();
    }
};

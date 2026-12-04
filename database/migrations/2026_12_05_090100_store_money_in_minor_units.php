<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tutarlar decimal(10,2) yerine alt birim (kuruş) cinsinden bigint olur ve
     * her satır kendi para birimini taşır. Mevcut işlemler kullanıcı başına
     * açılan "Ana hesap"a bağlanır.
     *
     * @var array<string, list<string>> tablo → para sütunları
     */
    private array $money = [
        'transactions' => ['amount'],
        'budgets' => ['amount'],
        'goals' => ['target_amount', 'current_amount'],
    ];

    public function up(): void
    {
        foreach ($this->money as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns, $table) {
                foreach ($columns as $column) {
                    $t->bigInteger($column.'_minor')->default(0)->after($column);
                }
                $t->char('currency', 3)->default('TRY')->after($columns[count($columns) - 1].'_minor');
                if ($table === 'transactions') {
                    $t->foreignId('account_id')->nullable()->after('user_id');
                }
            });

            $updates = ['currency' => DB::raw("(SELECT users.currency FROM users WHERE users.id = {$table}.user_id)")];
            foreach ($columns as $column) {
                $updates[$column.'_minor'] = DB::raw("ROUND({$column} * 100)");
            }
            DB::table($table)->update($updates);

            Schema::table($table, function (Blueprint $t) use ($columns) {
                $t->dropColumn($columns);
                // Varsayılan yalnızca eski satırları doldurmak içindi; yeni satırlar
                // para birimini açıkça vermek zorunda (yanlış birim sessizce yazılmaz).
                $t->char('currency', 3)->change();
            });
        }

        // Her kullanıcıya bir ana hesap; mevcut işlemler ona taşınır.
        $now = now();
        foreach (DB::table('users')->select('id', 'currency')->cursor() as $user) {
            $accountId = DB::table('accounts')->insertGetId([
                'user_id' => $user->id,
                'name' => 'Ana hesap',
                'type' => 'bank',
                'currency' => $user->currency ?: 'TRY',
                'opening_balance_minor' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('transactions')->where('user_id', $user->id)->update(['account_id' => $accountId]);
        }

        Schema::table('transactions', function (Blueprint $t) {
            $t->foreignId('account_id')->nullable(false)->change();
            $t->foreign('account_id')->references('id')->on('accounts')->restrictOnDelete();
            $t->index(['user_id', 'currency', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropForeign(['account_id']);
            // MySQL, user_id yabancı anahtarının kendi indeksini bileşik indeks onu
            // karşıladığı için kaldırmış olabilir; bileşik indeks silinmeden önce
            // özgün adıyla geri konur.
            $t->index('user_id', 'transactions_user_id_foreign');
            $t->dropIndex(['user_id', 'currency', 'date']);
        });

        foreach ($this->money as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    $t->decimal($column, 10, 2)->default(0)->after($column.'_minor');
                }
            });

            $updates = [];
            foreach ($columns as $column) {
                $updates[$column] = DB::raw("{$column}_minor / 100");
            }
            DB::table($table)->update($updates);

            Schema::table($table, function (Blueprint $t) use ($columns, $table) {
                $drop = array_map(fn ($c) => $c.'_minor', $columns);
                $drop[] = 'currency';
                if ($table === 'transactions') {
                    $drop[] = 'account_id';
                }
                $t->dropColumn($drop);
            });
        }

        DB::table('accounts')->delete();
    }
};

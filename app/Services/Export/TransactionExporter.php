<?php

namespace App\Services\Export;

use App\Models\Transaction;
use App\Queries\TransactionFilters;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Mysql;

/**
 * İşlem listesini dosyaya dönüştürür (ADR 0029). Filtreler ekrandaki listeyle
 * aynıdır (TransactionFilters); satırlar tarih sırasıyla, eskiden yeniye gelir.
 *
 * Satırlar modele dönüştürülmeden, kategori ve hesap adlarıyla tek sorguda
 * okunur ve yazıcıya akıtılır: bellek dosyanın boyutuyla büyümez.
 */
final class TransactionExporter
{
    public const FORMATS = ['csv', 'xlsx'];

    /** @param  array<string, mixed>  $filters */
    public function count(int $userId, array $filters): int
    {
        // Bölünmüş işlem, her payı için ayrı satır yazar (ADR 0038).
        return $this->query($userId, $filters)->count()
            + DB::table('transaction_splits')->whereIn('transaction_id', $this->query($userId, $filters)->select('transactions.id'))->count();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Generator<int, ExportRow>
     */
    public function rows(int $userId, array $filters, int $limit): Generator
    {
        $query = $this->query($userId, $filters)
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'transactions.account_id')
            ->orderBy('transactions.date')
            ->orderBy('transactions.id')
            ->limit($limit)
            ->select([
                'transactions.id', 'transactions.date', 'transactions.type', 'transactions.description',
                'transactions.amount_minor', 'transactions.currency', 'transactions.source', 'transactions.reverses_transaction_id',
                'categories.name as category', 'accounts.name as account',
            ]);

        // Akış sürerken ikinci sorgu çalışamaz: paylar önceden okunur.
        $splits = DB::table('transaction_splits')->join('categories', 'categories.id', '=', 'transaction_splits.category_id')
            ->whereIn('transaction_splits.transaction_id', $this->query($userId, $filters)->select('transactions.id'))
            ->orderByDesc('transaction_splits.amount_minor')->orderBy('transaction_splits.id')
            ->get(['transaction_splits.transaction_id', 'transaction_splits.amount_minor', 'categories.name'])
            ->groupBy('transaction_id')->all();

        // MySQL'de satırlar sunucudan akıtılır (tamponsuz): bellek satır sayısıyla
        // büyümez, 50 bin satırda okuma ~%25 kısalır. Okuma sürerken bu
        // bağlantıda başka sorgu çalışamaz; sayım ve denetim kaydı önceden
        // yapılır, yazıcılar sorgu atmaz. Bitince, hata ya da yarıda kesilen
        // indirmede de (üreteç yok edilirken) eski ayar geri gelir.
        $connection = $query->getConnection();
        assert($connection instanceof Connection);
        $pdo = $connection->getReadPdo();
        $mysql = in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'mariadb'], true);
        // PDO:: sabiti PHP 8.5'te kullanımdan kalkıyor; 8.3'te yenisi yok.
        $attribute = defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $buffered = $mysql ? $pdo->getAttribute($attribute) : null;
        if ($mysql) {
            $pdo->setAttribute($attribute, false);
        }

        try {
            yield from $this->map($query->cursor(), $splits, $limit);
        } finally {
            if ($mysql) {
                $pdo->setAttribute($attribute, $buffered);
            }
        }
    }

    /**
     * @param  iterable<object>  $cursor
     * @param  array<int, Collection<int, \stdClass>>  $splits  İşlem → payları.
     * @return Generator<int, ExportRow>
     */
    private function map(iterable $cursor, array $splits, int $limit): Generator
    {
        $written = 0;
        foreach ($cursor as $row) {
            $shares = $splits[$row->id] ?? null;
            // Yarım işlem yazılmaz: payların hepsi sığmıyorsa dosya burada biter.
            $written += 1 + ($shares?->count() ?? 0);
            if ($written > $limit) {
                return;
            }
            yield $this->row($row, $row->category, (int) $row->amount_minor - (int) ($shares?->sum('amount_minor') ?? 0));
            foreach ($shares ?? [] as $share) {
                yield $this->row($row, $share->name, (int) $share->amount_minor);
            }
        }
    }

    private function row(object $row, ?string $category, int $minor): ExportRow
    {
        return new ExportRow(
            date: (string) $row->date,
            type: $row->reverses_transaction_id === null ? (string) $row->type : 'reversal',
            description: $row->description === null ? null : (string) $row->description,
            category: $category,
            account: $row->account === null ? null : (string) $row->account,
            amountMinor: $minor * ($row->type === 'expense' ? -1 : 1),
            currency: (string) $row->currency,
            source: (string) $row->source,
        );
    }

    /** @param  array<string, mixed>  $filters */
    private function query(int $userId, array $filters): Builder
    {
        return TransactionFilters::apply(
            Transaction::query()->where('transactions.user_id', $userId),
            $userId,
            $filters,
        )->toBase();
    }

    /**
     * Sütun başlıkları ve değer adları, kullanıcının dilinde.
     *
     * @return array{sheet: string, headers: list<string>, types: array<string, string>, sources: array<string, string>}
     */
    public static function labels(string $locale): array
    {
        return $locale === 'en'
            ? [
                'sheet' => 'Transactions',
                'headers' => ['Date', 'Type', 'Description', 'Category', 'Account', 'Amount', 'Currency', 'Source'],
                'types' => ['income' => 'Income', 'expense' => 'Expense', 'reversal' => 'Refund/cancellation'],
                'sources' => [
                    Transaction::SOURCE_MANUAL => 'Manual', Transaction::SOURCE_IMPORT => 'Import', Transaction::SOURCE_SMS => 'SMS',
                    Transaction::SOURCE_RECURRING => 'Recurring', Transaction::SOURCE_INSTALLMENT => 'Instalment', Transaction::SOURCE_LOAN => 'Loan interest', Transaction::SOURCE_DEPOSIT => 'Deposit return', Transaction::SOURCE_ZAKAT => 'Zakat',
                ],
            ]
            : [
                'sheet' => 'İşlemler',
                'headers' => ['Tarih', 'Tür', 'Açıklama', 'Kategori', 'Hesap', 'Tutar', 'Para birimi', 'Kaynak'],
                'types' => ['income' => 'Gelir', 'expense' => 'Gider', 'reversal' => 'İade/iptal'],
                'sources' => [
                    Transaction::SOURCE_MANUAL => 'Elle', Transaction::SOURCE_IMPORT => 'İçe aktarma', Transaction::SOURCE_SMS => 'SMS',
                    Transaction::SOURCE_RECURRING => 'Düzenli', Transaction::SOURCE_INSTALLMENT => 'Taksit', Transaction::SOURCE_LOAN => 'Kredi faizi', Transaction::SOURCE_DEPOSIT => 'Mevduat getirisi', Transaction::SOURCE_ZAKAT => 'Zekât',
                ],
            ];
    }

    /** Kuruş cinsinden tutarı kayan nokta kullanmadan ondalık metne çevirir: -34999 → "-349.99". */
    public static function decimal(int $minor, string $separator = '.'): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);

        return $sign.intdiv($abs, 100).$separator.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}

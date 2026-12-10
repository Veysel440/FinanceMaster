<?php

namespace App\Services\Export;

use App\Models\Transaction;
use App\Queries\TransactionFilters;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use PDO;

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
        return $this->query($userId, $filters)->count();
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
                'transactions.date', 'transactions.type', 'transactions.description',
                'transactions.amount_minor', 'transactions.currency', 'transactions.source',
                'categories.name as category', 'accounts.name as account',
            ]);

        // MySQL'de satırlar sunucudan akıtılır (tamponsuz): bellek satır sayısıyla
        // büyümez, 50 bin satırda okuma ~%25 kısalır. Okuma sürerken bu
        // bağlantıda başka sorgu çalışamaz; sayım ve denetim kaydı önceden
        // yapılır, yazıcılar sorgu atmaz. Bitince, hata ya da yarıda kesilen
        // indirmede de (üreteç yok edilirken) eski ayar geri gelir.
        $connection = $query->getConnection();
        assert($connection instanceof Connection);
        $pdo = $connection->getReadPdo();
        $mysql = in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'mariadb'], true);
        $buffered = $mysql ? $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) : null;
        if ($mysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        }

        try {
            yield from $this->map($query->cursor());
        } finally {
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            }
        }
    }

    /**
     * @param  iterable<object>  $cursor
     * @return Generator<int, ExportRow>
     */
    private function map(iterable $cursor): Generator
    {
        foreach ($cursor as $row) {
            yield new ExportRow(
                date: (string) $row->date,
                type: (string) $row->type,
                description: $row->description === null ? null : (string) $row->description,
                category: $row->category === null ? null : (string) $row->category,
                account: $row->account === null ? null : (string) $row->account,
                amountMinor: (int) $row->amount_minor * ($row->type === 'expense' ? -1 : 1),
                currency: (string) $row->currency,
                source: (string) $row->source,
            );
        }
    }

    /** @param  array<string, mixed>  $filters */
    private function query(int $userId, array $filters): Builder
    {
        return TransactionFilters::apply(
            Transaction::query()->where('transactions.user_id', $userId),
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
                'types' => ['income' => 'Income', 'expense' => 'Expense'],
                'sources' => [
                    Transaction::SOURCE_MANUAL => 'Manual', Transaction::SOURCE_IMPORT => 'Import', Transaction::SOURCE_SMS => 'SMS',
                    Transaction::SOURCE_RECURRING => 'Recurring', Transaction::SOURCE_INSTALLMENT => 'Instalment',
                ],
            ]
            : [
                'sheet' => 'İşlemler',
                'headers' => ['Tarih', 'Tür', 'Açıklama', 'Kategori', 'Hesap', 'Tutar', 'Para birimi', 'Kaynak'],
                'types' => ['income' => 'Gelir', 'expense' => 'Gider'],
                'sources' => [
                    Transaction::SOURCE_MANUAL => 'Elle', Transaction::SOURCE_IMPORT => 'İçe aktarma', Transaction::SOURCE_SMS => 'SMS',
                    Transaction::SOURCE_RECURRING => 'Düzenli', Transaction::SOURCE_INSTALLMENT => 'Taksit',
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

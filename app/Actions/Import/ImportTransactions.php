<?php

namespace App\Actions\Import;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Onaylanan ekstre satırlarını işlem olarak yazar. Hepsi tek veritabanı
 * işlemindedir: bir satır hata verirse hiçbiri yazılmaz, yarım içe aktarma
 * kalmaz. Her işlem normal kayıt yolundan geçer (denetim kaydı, bütçe uyarısı).
 * Kullanılan sütun eşlemesi verilirse aynı işlemde şablon olarak öğrenilir
 * (ADR 0020); içe aktarma geri alınırsa şablon da yazılmaz.
 */
class ImportTransactions
{
    public function __construct(
        private CreateTransaction $create,
        private RememberImportTemplate $templates,
    ) {}

    /**
     * @param  list<array{date: string, type: string, amount: string, description?: string|null, category_id: int}>  $rows
     * @param  array{headers: list<string|null>, mapping: array<string, mixed>, name?: string|null}|null  $template
     * @return int Yazılan işlem sayısı.
     */
    public function handle(int $userId, int $accountId, array $rows, ?array $template = null): int
    {
        return DB::transaction(function () use ($userId, $accountId, $rows, $template) {
            foreach ($rows as $row) {
                $this->create->handle($userId, [
                    'account_id' => $accountId,
                    'category_id' => (int) $row['category_id'],
                    'type' => $row['type'],
                    'amount' => $row['amount'],
                    'date' => $row['date'],
                    'description' => $row['description'] ?? null,
                    'source' => Transaction::SOURCE_IMPORT,
                ]);
            }

            if ($template !== null) {
                $mapping = $template['mapping'];
                $this->templates->handle(
                    $userId,
                    array_map(fn ($h) => (string) $h, $template['headers']),
                    [
                        'date_column' => isset($mapping['date_column']) ? (int) $mapping['date_column'] : null,
                        'description_column' => isset($mapping['description_column']) ? (int) $mapping['description_column'] : null,
                        'amount_column' => isset($mapping['amount_column']) ? (int) $mapping['amount_column'] : null,
                        'debit_column' => isset($mapping['debit_column']) ? (int) $mapping['debit_column'] : null,
                        'credit_column' => isset($mapping['credit_column']) ? (int) $mapping['credit_column'] : null,
                    ],
                    (bool) ($mapping['invert'] ?? false),
                    $template['name'] ?? null,
                );
            }

            return count($rows);
        });
    }
}

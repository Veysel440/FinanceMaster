<?php

namespace App\Actions\Import;

use App\Actions\Transactions\CreateTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Onaylanan ekstre satırlarını işlem olarak yazar. Hepsi tek veritabanı
 * işlemindedir: bir satır hata verirse hiçbiri yazılmaz, yarım içe aktarma
 * kalmaz. Her işlem normal kayıt yolundan geçer (denetim kaydı, bütçe uyarısı).
 */
class ImportTransactions
{
    public function __construct(private CreateTransaction $create) {}

    /**
     * @param  list<array{date: string, type: string, amount: string, description?: string|null, category_id: int}>  $rows
     * @return int Yazılan işlem sayısı.
     */
    public function handle(int $userId, int $accountId, array $rows): int
    {
        return DB::transaction(function () use ($userId, $accountId, $rows) {
            foreach ($rows as $row) {
                $this->create->handle($userId, [
                    'account_id' => $accountId,
                    'category_id' => (int) $row['category_id'],
                    'type' => $row['type'],
                    'amount' => $row['amount'],
                    'date' => $row['date'],
                    'description' => $row['description'] ?? null,
                ]);
            }

            return count($rows);
        });
    }
}

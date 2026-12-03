<?php

namespace App\Actions\Transactions;

use App\Services\BudgetAlertRelay;
use Illuminate\Support\Facades\DB;

/**
 * İşlem yazan Action'ların ortak adımı: commit'ten sonra outbox'taki yeni
 * bütçe uyarılarını gönder. İşlem geri alınırsa callback hiç çalışmaz ve
 * pending satırlar da geri alındığı için uyarı da kalmaz.
 */
trait RecordsTransactionEffects
{
    /** @param  list<int>  $alertIds */
    protected function deliverAlertsAfterCommit(array $alertIds): void
    {
        if ($alertIds === []) {
            return;
        }

        DB::afterCommit(fn () => app(BudgetAlertRelay::class)->deliver($alertIds));
    }
}

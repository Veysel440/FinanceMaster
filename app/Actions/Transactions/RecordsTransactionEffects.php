<?php

namespace App\Actions\Transactions;

use App\Jobs\DeliverBudgetAlerts;

/**
 * İşlem yazan Action'ların ortak adımı: commit'ten sonra outbox'taki yeni
 * bütçe uyarılarını kuyruktaki işe ver. İşlem geri alınırsa iş hiç
 * kuyruğa girmez ve pending satırlar da geri alındığı için uyarı da kalmaz.
 */
trait RecordsTransactionEffects
{
    /** @param  list<int>  $alertIds */
    protected function deliverAlertsAfterCommit(array $alertIds): void
    {
        if ($alertIds === []) {
            return;
        }

        DeliverBudgetAlerts::dispatch($alertIds)->afterCommit();
    }
}

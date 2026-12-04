<?php

namespace App\Actions\Transfers;

use App\Models\Transfer;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;

/** Transfer düzenlenmez; yanlışsa silinip yenisi girilir (ikisi de denetim kaydında görünür). */
class DeleteTransfer
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    public function handle(Transfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $before = $this->audit->snapshot($transfer);
            $transfer->delete();
            $this->audit->deleted('transfer', $transfer, $before);
        });

        $this->log->transferDeleted($transfer->user_id, $transfer->id);
    }
}

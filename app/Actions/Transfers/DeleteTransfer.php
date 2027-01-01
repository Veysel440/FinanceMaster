<?php

namespace App\Actions\Transfers;

use App\Exceptions\DomainConflict;
use App\Models\GoalAutosaveRun;
use App\Models\PortfolioTrade;
use App\Models\Transfer;
use App\Services\AuditLogger;
use App\Services\Debts\DebtLinks;
use App\Services\FinancialLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/** Transfer düzenlenmez; yanlışsa silinip yenisi girilir (ikisi de denetim kaydında görünür). */
class DeleteTransfer
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
        private DebtLinks $debts,
    ) {}

    public function handle(Transfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            // Otomatik birikimin transferi hedef katkısıyla birlikte geri alınır;
            // tek başına silinirse hedef ile hesaplar ayrışır (ADR 0032).
            //
            // Bağ kilitsiz okunur: bağ yalnızca kurulurken (yeni transferle) ve
            // geri almada (dolu → boş) değişir. Geri alma sürerken commit edilmiş
            // bağ görünür ve 409 döner; bitince transfer zaten silinmiştir (404).
            // Çalışma satırını kilitlemek, geri almanın birincil anahtar → ikincil
            // indeks sırasıyla çaprazlanıp kilitlenmeye (deadlock) yol açıyordu.
            if (GoalAutosaveRun::where('transfer_id', $transfer->id)->exists()) {
                throw new DomainConflict('autosave_linked', __('errors.transfer.autosaveLinked'));
            }
            // Portföy kaydının transferi kayıtla birlikte değişir ya da silinir (ADR 0040).
            if (PortfolioTrade::where('transfer_id', $transfer->id)->exists()) {
                throw new DomainConflict('portfolio_linked', __('errors.transfer.portfolioLinked'));
            }
            // Borç, kredi, gün ve vadeli hesabın transferi de kaydıyla birlikte yönetilir (ADR 0043).
            $owner = $this->debts->for([$transfer->id])[$transfer->id]['kind'] ?? null;
            if ($owner !== null) {
                throw match ($owner) {
                    'circle' => new DomainConflict('circle_linked', __('errors.transfer.circleLinked')),
                    'deposit' => new DomainConflict('deposit_linked', __('errors.transfer.depositLinked')),
                    default => new DomainConflict('debt_linked', __('errors.transfer.debtLinked')),
                };
            }
            // Aynı anda silinmiş (ya da geri alınmış) transfer için ikinci silme ve denetim kaydı yazılmaz.
            $locked = Transfer::whereKey($transfer->id)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(Transfer::class, [$transfer->id]);
            $before = $this->audit->snapshot($locked);
            // Güvenlik ağı: bağ denetimini atlayan bir yolda RESTRICT kısıtı silmeyi reddeder.
            $locked->delete();
            $this->audit->deleted('transfer', $locked, $before);
        });

        $this->log->transferDeleted($transfer->user_id, $transfer->id);
    }
}

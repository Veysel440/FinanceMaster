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
                throw new DomainConflict('autosave_linked', 'Bu transfer otomatik birikimle bir hedefe bağlı. Hedefin katkılarından otomatik birikimi geri al.');
            }
            // Portföy kaydının transferi kayıtla birlikte değişir ya da silinir (ADR 0040).
            if (PortfolioTrade::where('transfer_id', $transfer->id)->exists()) {
                throw new DomainConflict('portfolio_linked', 'Bu transfer bir altın ya da döviz kaydına bağlı. Portföydeki kaydı düzelt ya da sil.');
            }
            // Borç ve kredi ödemesinin transferi de kaydıyla birlikte yönetilir (ADR 0043).
            if ($this->debts->for([$transfer->id]) !== []) {
                throw new DomainConflict('debt_linked', 'Bu transfer bir borca ya da krediye bağlı. Borçlar sayfasındaki kaydı düzelt ya da sil.');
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

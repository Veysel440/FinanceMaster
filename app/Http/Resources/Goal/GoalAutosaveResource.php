<?php

namespace App\Http\Resources\Goal;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\GoalAutosave;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GoalAutosave */
class GoalAutosaveResource extends JsonResource
{
    public function __construct(GoalAutosave $resource, private string $currency)
    {
        parent::__construct($resource);
    }

    public function toArray($request)
    {
        return [
            /** @var 'fixed'|'percent' */
            'mode' => $this->mode,
            /** Her ay ayrılan tutar (mode=fixed), ondalık metin; yoksa null. */
            'amount' => $this->amount_minor === null ? null : Money::ofMinor($this->amount_minor, Currency::from($this->currency))->toDecimal(),
            /** Önceki ayın gelirinin yüzdesi (mode=percent), "12.50"; yoksa null. */
            'percent' => $this->percent_bp === null ? null : number_format($this->percent_bp / 100, 2, '.', ''),
            'day' => $this->day,
            /** Aynı tutar hesaplar arasında taşınır mı. */
            'moves_money' => $this->movesMoney(),
            /** Transfer hesabı silinmiş: yeni hesap seçilene kadar plan çalışmaz. */
            'needs_accounts' => $this->needsAccounts(),
            'from_account_id' => $this->from_account_id,
            'to_account_id' => $this->to_account_id,
            'paused' => $this->paused_at !== null,
            /** Sonraki çalışma günü (Y-m-d). */
            'next_run_on' => $this->next_run_on->format('Y-m-d'),
            /** Son çalıştığı ay (YYYY-MM); hiç çalışmadıysa null. */
            'last_period' => $this->last_period,
            /** @var 'saved'|'nothing'|'insufficient'|'account_unavailable'|'completed'|null */
            'last_status' => $this->last_status,
        ];
    }
}

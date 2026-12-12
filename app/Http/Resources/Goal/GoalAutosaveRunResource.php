<?php

namespace App\Http\Resources\Goal;

use App\Models\GoalAutosaveRun;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GoalAutosaveRun */
class GoalAutosaveRunResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'goal_id' => $this->goal_id,
            /** İşlenen ay ("2026-03"). */
            'period' => $this->period,
            /** @var 'saved'|'nothing'|'insufficient'|'account_unavailable'|'completed' */
            'status' => $this->status,
            /** Ayrılan tutar, alt birim (kuruş). Geri alınsa da kayıt için kalır. */
            'amount_minor' => $this->amount_minor,
            'ran_on' => $this->ran_on->format('Y-m-d'),
            /** Bağlı katkı; geri alınınca null. */
            'goal_contribution_id' => $this->goal_contribution_id,
            /** Bağlı transfer (hesaplar seçildiyse); geri alınınca null. */
            'transfer_id' => $this->transfer_id,
            /** Geri alınma anı (ISO 8601); geri alınmadıysa null. */
            'reversed_at' => $this->reversed_at?->toIso8601String(),
            /** Geri alınabilir mi: para ayrılmış ve henüz geri alınmamış. */
            'reversible' => $this->isReversible() && $this->goal_contribution_id !== null,
        ];
    }
}

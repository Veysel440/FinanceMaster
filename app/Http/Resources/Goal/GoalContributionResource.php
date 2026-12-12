<?php

namespace App\Http\Resources\Goal;

use App\Models\GoalContribution;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GoalContribution */
class GoalContributionResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'goal_id' => $this->goal_id,
            /** İşaretli ondalık metin: "1500.00" ayrılan, "-250.00" geri alınan. */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'date' => $this->date->format('Y-m-d'),
            'note' => $this->note,
            /** Hedef açılırken girilen başlangıç birikimi. */
            'is_opening' => $this->is_opening,
            /**
             * Otomatik birikimden geldiyse çalışmanın kimliği: katkı silinmez,
             * `POST /goals/{goal}/autosave/runs/{run}/reverse` ile geri alınır.
             *
             * @var int|null
             */
            'autosave_run_id' => $this->getAttribute('autosave_run_id'),
        ];
    }
}

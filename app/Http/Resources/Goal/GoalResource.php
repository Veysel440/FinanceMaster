<?php

namespace App\Http\Resources\Goal;

use App\Models\Goal;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Goal */
class GoalResource extends JsonResource
{
    public function toArray($request)
    {
        $progress = $this->progress();

        return [
            'id' => $this->id,
            'title' => $this->title,
            /** Ondalık metin ("120000.00"). */
            'target_amount' => $this->target_amount->toDecimal(),
            'current_amount' => $this->current_amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'end_date' => $this->end_date->format('Y-m-d'),
            /** Yüzde, iki basamak ("65.42"). */
            'progress' => $progress,
            /** @var 'completed'|'ongoing' */
            'status' => bccomp($progress, '100', 2) >= 0 ? 'completed' : 'ongoing',
        ];
    }
}

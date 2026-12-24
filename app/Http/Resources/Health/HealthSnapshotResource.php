<?php

namespace App\Http\Resources\Health;

use App\Models\FinancialHealthSnapshot;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinancialHealthSnapshot */
class HealthSnapshotResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'month' => $this->month->format('Y-m'),
            'version' => $this->version,
            /** @var int|null O ay veri yetersizse null. */
            'score' => $this->score,
            'coverage_percent' => $this->coverage,
            /** @var array<string, int|null> Bileşen puanları. */
            'components' => $this->components,
        ];
    }
}

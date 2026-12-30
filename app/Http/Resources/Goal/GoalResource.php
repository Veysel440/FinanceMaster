<?php

namespace App\Http\Resources\Goal;

use App\Models\Goal;
use App\Support\BusinessDate;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Goal */
class GoalResource extends JsonResource
{
    public function toArray($request)
    {
        $progress = $this->progress();
        $forecast = $this->forecast(BusinessDate::today());

        return [
            'id' => $this->id,
            'title' => $this->title,
            /** Ondalık metin ("120000.00"). */
            'target_amount' => $this->target_amount->toDecimal(),
            'current_amount' => $this->current_amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            'end_date' => $this->end_date->format('Y-m-d'),
            /** Arşivde mi; arşivlenmiş hedef salt okunurdur (ADR 0032). */
            'archived' => $this->archived_at !== null,
            /** Yüzde, iki basamak ("65.42"). */
            'progress' => $progress,
            /** @var 'completed'|'ongoing' */
            'status' => bccomp($progress, '100', 2) >= 0 ? 'completed' : 'ongoing',
            /** Hedefe kalan (ulaşıldıysa "0.00"). */
            'remaining' => $this->remaining()->toDecimal(),
            /** Son tarihe kalan tam ay, en az 1. */
            'months_left' => $this->monthsLeft(),
            /** Son tarihe yetişmek için her ay ayrılması gereken tutar. */
            'monthly_needed' => $this->monthlyNeeded()->toDecimal(),
            /** Son üç aydaki katkıların aylık ortalaması (açılış katkısı hariç). */
            'recent_monthly' => $this->recentMonthly()->toDecimal(),
            /** Bu hızla yetişir mi; tamamlanmış hedefte null. */
            'on_track' => $this->onTrack(),
            /**
             * Son üç ayın hızıyla bitiş tahmini. `none`: katkı yok, `too_long`: 100 yıldan uzun; ikisinde ve
             * tamamlanmış hedefte (`done`) ay null'dur. `slack`: son tarihten kaç ay önce (eksi: sonra) biter.
             *
             * @var array{state: 'done'|'none'|'too_long'|'ok', month: string|null, slack: int|null}
             */
            'forecast' => ['state' => $forecast['state'], 'month' => $forecast['finish']?->format('Y-m'), 'slack' => $forecast['slack']],
            /** Otomatik birikim planı; kurulmadıysa null (ADR 0025). */
            'autosave' => $this->autosave === null ? null : new GoalAutosaveResource($this->autosave, $this->currency),
        ];
    }
}

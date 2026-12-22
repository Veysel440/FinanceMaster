<?php

namespace App\Http\Resources\Budget;

use App\Domain\Budget\BudgetPeriods;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir bütçe döneminin çözülmüş sınırları (ADR 0039).
 *
 * @property array{periods: BudgetPeriods, month: string, current: string} $resource
 */
class BudgetPeriodResource extends JsonResource
{
    public function toArray($request)
    {
        $periods = $this->resource['periods'];
        $month = $this->resource['month'];
        $period = $periods->of($month);

        return [
            /** Dönemin adı olan ay ("2026-12"); bütçelerin `month` alanıyla aynıdır. */
            'month' => $period->month,
            /** Harcamanın sayıldığı ilk gün. */
            'start' => $period->start->toDateString(),
            /** Son gün (dahil). */
            'end' => $period->end->toDateString(),
            /** Bugün bu dönemde mi? */
            'is_current' => $month === $this->resource['current'],
            /** Başlangıç elle mi seçildi? */
            'is_moved' => (bool) $periods->isMoved($month),
            /** Kuralın verdiği başlangıç (tatil kayması dahil); elle seçilmediyse `start` ile aynıdır. */
            'rule_start' => $periods->ruleStartOf($month),
            /**
             * Elle seçilebilecek ilk ve son başlangıç; dönem takvim ayıysa seçilemez, null.
             *
             * @var array{from: string, to: string}|null
             */
            'move_range' => $periods->isCalendar() ? null : array_combine(['from', 'to'], $periods->moveRange($month)),
        ];
    }
}

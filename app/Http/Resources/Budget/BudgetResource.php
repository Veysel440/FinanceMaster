<?php

namespace App\Http\Resources\Budget;

use App\Domain\Money\Money;
use App\Models\Budget;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Budget */
class BudgetResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'category' => $this->category ? $this->category->name : null,
            'category_id' => $this->category_id,
            /** Aylık limit, ondalık metin ("5000.00"). */
            'amount' => $this->amount->toDecimal(),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** Dönemin adı olan ay ("2026-12"). */
            'month' => $this->month->format('Y-m'),
            /**
             * Harcamanın sayıldığı ilk ve son gün; varsayılan takvim ayıdır (ADR 0039).
             *
             * @var array{start: string, end: string}|null
             */
            'period' => $this->period ?? null,
            /**
             * Önceki dönemlerden devreden (ADR 0041); kategori devretmiyorsa null. `carried` eksi
             * olabilir. `provisional`: önceki dönem henüz kapanmadı, tutar değişebilir.
             *
             * `steps`: devri oluşturan kesintisiz önceki dönemler, eskiden yeniye.
             *
             * @var array{mode: 'surplus'|'both', carried: string, available: string, provisional: bool, steps: list<array{month: string, limit: string, carried: string, spent: string, next: string}>}|null
             */
            'rollover' => $this->carry === null ? null : [
                'mode' => $this->carry->rule->mode->value,
                'carried' => Money::ofMinor($this->carry->minor, $this->amount->currency)->toDecimal(),
                'available' => Money::ofMinor($this->amount->minor + $this->carry->minor, $this->amount->currency)->toDecimal(),
                'provisional' => $this->carry->provisional,
                'steps' => array_map(
                    fn (string $month, array $step) => ['month' => $month, ...array_map(fn (int $minor) => Money::ofMinor($minor, $this->amount->currency)->toDecimal(), $step)],
                    array_keys($this->carry->steps), $this->carry->steps,
                ),
            ],
            /**
             * Dönemin harcama durumu, devir dahil sınıra göre; tutarlar ondalık metin ("450.00").
             *
             * @var array{status: 'ok'|'exceeded', spent: string, remaining: string, percent: string, message: string}|null
             */
            'status' => $this->status ?? null,
            /**
             * Süren dönemin gidişi; başka dönemin bütçesinde null. `projected`: bu hızla dönem sonundaki harcama,
             * `daily_left`: bugün dahil kalan günlerin günlük payı, `upcoming`: harcananın ileri tarihli kısmı,
             * `fast`: sınır henüz aşılmadı ama bu hızla aşılır.
             *
             * @var array{projected: string, daily_left: string, upcoming: string, fast: bool}|null
             */
            'pace' => $this->pace === null ? null : [
                'projected' => Money::ofMinor($this->pace['projected'], $this->amount->currency)->toDecimal(),
                'daily_left' => Money::ofMinor($this->pace['daily_left'], $this->amount->currency)->toDecimal(),
                'upcoming' => Money::ofMinor($this->pace['upcoming'], $this->amount->currency)->toDecimal(),
                'fast' => $this->pace['fast'],
            ],
        ];
    }
}

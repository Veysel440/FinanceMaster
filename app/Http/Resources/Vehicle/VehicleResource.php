<?php

namespace App\Http\Resources\Vehicle;

use App\Http\Resources\Planning\Money;
use App\Models\FuelFill;
use App\Models\Vehicle;
use App\Services\Projects\ProjectReport;
use App\Services\Vehicles\FuelReport;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Son günleri, maliyeti ve yakıtı izlenen araç (ADR 0089, 0090). Son günler o gün dâhildir.
 *
 * @mixin Vehicle
 */
class VehicleResource extends JsonResource
{
    /** Gönderilen en çok yakıt kaydı. */
    private const FILLS = 10;

    public function toArray($request)
    {
        $today = BusinessDate::today()->startOfDay();
        $left = fn (?CarbonImmutable $day): ?int => $day === null ? null : (int) $today->diffInDays($day);
        $current = Vehicle::currentMtv($today);

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'project_id' => $this->project_id,
            'project' => $this->project?->name,
            /** Bu araç için MTV ödeniyor. */
            'mtv' => (bool) $this->mtv,
            /**
             * Bir MTV taksiti, TL; kullanıcı yazar.
             *
             * @var string|null
             */
            'mtv_amount' => $this->mtv_minor === null ? null : Money::decimal($this->mtv_minor, 'TRY'),
            /**
             * Günü gelen taksit ve ödendi işareti; MTV ödenmiyorsa null.
             *
             * @var array{due: string, paid: bool}|null
             */
            'mtv_current' => $this->mtv ? ['due' => $current->toDateString(), 'paid' => $this->isMtvPaid($current)] : null,
            'inspection_on' => $this->inspection_on?->toDateString(),
            'exhaust_on' => $this->exhaust_on?->toDateString(),
            'insurance_on' => $this->insurance_on?->toDateString(),
            'casco_on' => $this->casco_on?->toDateString(),
            /** Artık izlenmiyorsa bırakıldığı gün. */
            'closed_on' => $this->closed_on?->toDateString(),
            /**
             * Son günler, gösterim sırasıyla; `mtv` ödenmemiş ilk taksittir ve MTV ödenmiyorsa yoktur.
             * `left`: kalan gün, 0 bugün, eksi geçti. Tarihi yazılmamışsa ikisi de null.
             *
             * @var list<array{kind: 'mtv'|'inspection_on'|'exhaust_on'|'insurance_on'|'casco_on', until: string|null, left: int|null}>
             */
            'deadlines' => collect([...($this->mtv ? ['mtv' => $this->nextMtv($today)] : []), ...$this->resource->only(array_keys(Vehicle::DATES))])
                ->map(fn (?CarbonImmutable $day, string $kind) => ['kind' => $kind, 'until' => $day?->toDateString(), 'left' => $left($day)])->values()->all(),
            /**
             * Bağlı projenin maliyeti, para birimi başına: `net` gider eksi iade, `monthly` bitmiş ayların (`averaged_months`)
             * ortalaması; bitmiş ay yoksa null. Araç izlenmiyorsa boş.
             *
             * @var list<array{currency: 'TRY'|'USD'|'EUR', net: string, monthly: string|null, averaged_months: int}>
             */
            'costs' => $this->costs(),
            /**
             * Tüketim ve kilometre başına maliyet; yakıt kaydı yoksa ya da araç izlenmiyorsa null.
             *
             * `average`, `latest`: 100 km'de litre ("7.1"), iki dolu depo yoksa null; `km` ortalamanın yolu. `per_km` yakıt,
             * `total_per_km` projedeki bütün giderler; `from`, `to` ve `total_km` onun dönemi. `fills`: en yeni önce, en çok 10; `amount` iadeler düşülmüş.
             *
             * @var array{average: string|null, latest: string|null, km: int, currency: 'TRY'|'USD'|'EUR'|null, per_km: string|null, total_per_km: string|null, total_km: int, from: string, to: string, count: int, fills: list<array{transaction_id: int, date: string, km: int, litres: string, full: bool, amount: string, currency: 'TRY'|'USD'|'EUR'}>}|null
             */
            'fuel' => $this->fuel(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function costs(): array
    {
        if ($this->project === null || $this->closed_on !== null) {
            return [];
        }
        $costs = [];
        foreach (ProjectReport::of($this->project) as $currency => $r) {
            $costs[] = ['currency' => $currency, 'net' => Money::decimal($r['net'], $currency), 'monthly' => $r['monthly'] === null ? null : Money::decimal($r['monthly'], $currency), 'averaged_months' => $r['averaged']];
        }

        return $costs;
    }

    /** @return array<string, mixed>|null */
    private function fuel(): ?array
    {
        $r = $this->closed_on === null ? FuelReport::of($this->resource) : null;
        if ($r === null || $r['fills']->isEmpty()) {
            return null;
        }
        $tenths = fn (?int $n): ?string => $n === null ? null : intdiv($n, 10).'.'.($n % 10);
        $money = fn (?int $minor): ?string => $minor === null ? null : Money::decimal($minor, (string) $r['currency']);

        return [
            'average' => $tenths($r['average']),
            'latest' => $tenths($r['latest']),
            'km' => $r['km'],
            'currency' => $r['currency'],
            'per_km' => $money($r['per_km']),
            'total_per_km' => $money($r['total_per_km']),
            'total_km' => $r['total_km'],
            'from' => $r['fills']->first()->transaction->date->toDateString(),
            'to' => $r['fills']->last()->transaction->date->toDateString(),
            'count' => $r['fills']->count(),
            'fills' => $r['fills']->reverse()->take(self::FILLS)->map(fn (FuelFill $f) => [
                'transaction_id' => $f->transaction_id,
                'date' => $f->transaction->date->toDateString(),
                'km' => $f->odometer_km,
                'litres' => $f->litres(),
                'full' => $f->is_full,
                'amount' => Money::decimal($f->transaction->amount->minor - $f->transaction->reversedMinor(), $f->transaction->currency),
                'currency' => $f->transaction->currency,
            ])->values()->all(),
        ];
    }
}

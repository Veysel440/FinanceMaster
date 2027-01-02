<?php

namespace App\Services\Planning;

use App\Models\Rent;
use App\Models\StockDay;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Services\Rents\RentTaxReport;
use App\Services\Zakat\ZakatBook;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tutarı kesin olmayan son günler (ADR 0087, 0089, 0092): kira yenilemesi, iadenin ve garantinin son günü,
 * aracın MTV, muayene, egzoz, trafik sigortası ve kasko günü, kira beyannamesi ve vergisinin ikinci taksidi, zekât günü (ADR 0103),
 * kullanıcının yazdığı borsa günleri (ADR 0098). Saklanmaz, kayıtlardan hesaplanır; takvim ve hatırlatma aynı günleri buradan okur.
 */
final class Deadlines
{
    public const RENT = 'rent_renewal';

    public const RETURN = 'return_by';

    public const WARRANTY = 'warranty_end';

    public const VEHICLE_TAX = 'vehicle_tax';

    public const INSPECTION = 'inspection_end';

    public const EXHAUST = 'exhaust_end';

    public const INSURANCE = 'insurance_end';

    public const CASCO = 'casco_end';

    public const RENT_TAX = 'rent_tax_filing';

    public const RENT_TAX_SECOND = 'rent_tax_second';

    public const ZAKAT = 'zakat_due';

    /**
     * İki gün arasındakiler, iki uç dâhil.
     *
     * @return list<array{kind: string, ref_id: int, date: CarbonImmutable, title: string, rent?: Rent, amount_minor?: int|null}>
     */
    public function between(int $userId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $found = [];

        // Biten, durdurulan ya da hesabı arşivlenen kira yenilenmez.
        $rents = Rent::with('rule.category:id,name')->where('user_id', $userId)
            ->whereHas('rule', fn (Builder $q) => $q->whereNull('paused_at')->whereNotNull('next_run_on')
                ->whereHas('account', fn (Builder $a) => $a->whereNull('archived_at')))->get();
        foreach ($rents as $rent) {
            for ($year = max(1, $from->year - $rent->started_on->year); ($date = $rent->started_on->addYearsNoOverflow($year))->lessThanOrEqualTo($to); $year++) {
                if ($date->greaterThanOrEqualTo($from) && ! $rent->rule->end_date?->lessThan($date)) {
                    $found[] = ['kind' => self::RENT, 'ref_id' => $rent->id, 'date' => $date, 'title' => $rent->rule->description ?: (string) $rent->rule->category?->name, 'rent' => $rent];
                }
            }
        }

        foreach (Warranty::where('user_id', $userId)->whereNull('closed_on')->where('delivered_on', '<=', $to->toDateString())->get() as $item) {
            foreach ([self::RETURN => $item->returnUntil(), self::WARRANTY => $item->warrantyUntil()] as $kind => $date) {
                if ($date?->betweenIncluded($from, $to)) {
                    $found[] = ['kind' => $kind, 'ref_id' => $item->id, 'date' => $date, 'title' => $item->name];
                }
            }
        }

        foreach (Vehicle::where('user_id', $userId)->whereNull('closed_on')->get() as $car) {
            foreach ($car->mtv ? Vehicle::mtvDues($from, $to) : [] as $date) {
                if (! $car->isMtvPaid($date)) {
                    $found[] = ['kind' => self::VEHICLE_TAX, 'ref_id' => $car->id, 'date' => $date, 'title' => $car->name, 'amount_minor' => $car->mtv_minor];
                }
            }
            foreach (Vehicle::DATES as $field => $kind) {
                if ($car->{$field}?->betweenIncluded($from, $to)) {
                    $found[] = ['kind' => $kind, 'ref_id' => $car->id, 'date' => $car->{$field}, 'title' => $car->name];
                }
            }
        }

        foreach (RentTaxReport::deadlines($userId, $from, $to, BusinessDate::today()) as $d) {
            $found[] = ['kind' => $d['second'] ? self::RENT_TAX_SECOND : self::RENT_TAX, 'ref_id' => $d['year'], 'date' => $d['date'], 'title' => __('rentTax.reminder', ['year' => $d['year']])];
        }

        $zakat = ZakatBook::dueOn($userId);
        if ($zakat?->betweenIncluded($from, $to)) {
            $found[] = ['kind' => self::ZAKAT, 'ref_id' => $zakat->year, 'date' => $zakat, 'title' => __('zakat.reminder')];
        }

        // Bölüm kapalıyken günler silinmez, yalnızca gösterilmez.
        $days = config('stocks.enabled') ? StockDay::where('user_id', $userId)->whereBetween('on_date', [$from->toDateString(), $to->toDateString()])->orderBy('id')->get() : [];
        foreach ($days as $day) {
            $found[] = ['kind' => $day->kind, 'ref_id' => $day->id, 'date' => $day->on_date, 'title' => $day->name];
        }

        return $found;
    }
}

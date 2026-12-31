<?php

namespace App\Services\Planning;

use App\Models\Rent;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ödeme olmayan son günler (ADR 0087): kira yenilemesi, iadenin ve garantinin son günü.
 * Saklanmaz, kayıtlardan hesaplanır; takvim ve hatırlatma aynı günleri buradan okur.
 */
final class Deadlines
{
    public const RENT = 'rent_renewal';

    public const RETURN = 'return_by';

    public const WARRANTY = 'warranty_end';

    /**
     * İki gün arasındakiler, iki uç dâhil.
     *
     * @return list<array{kind: string, ref_id: int, date: CarbonImmutable, title: string, rent?: Rent}>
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

        return $found;
    }
}

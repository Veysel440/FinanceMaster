<?php

namespace App\Actions\Rents;

use App\Actions\Recurring\SaveRecurringRule;
use App\Exceptions\DomainConflict;
use App\Models\Rent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Kullanıcının onayladığı yeni kirayı düzenli ödemeye yazar (ADR 0088). Kaydedilmiş ödemelere dokunmaz. */
class RaiseRent
{
    public function __construct(private SaveRecurringRule $save) {}

    public function handle(Rent $rent, string $amount, int $fromMinor, CarbonImmutable $renewal): void
    {
        DB::transaction(function () use ($rent, $amount, $fromMinor, $renewal) {
            // Zamanlayıcı kuralı ilerletmiş ya da kural başka sekmede değişmiş olabilir.
            $rule = $rent->rule()->lockForUpdate()->firstOrFail();
            if (! $rent->setRelation('rule', $rule)->canRaiseFor($renewal)) {
                throw new DomainConflict('rent_not_ready', __('rent.apply.notReady'));
            }
            $rent->update(['raised_for' => $renewal->toDateString(), 'raised_from_minor' => $fromMinor]);
            $this->save->update($rule, ['amount' => $amount]);
        }, attempts: 3);
    }
}

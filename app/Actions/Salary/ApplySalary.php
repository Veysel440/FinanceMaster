<?php

namespace App\Actions\Salary;

use App\Actions\Recurring\SaveRecurringRule;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\SalaryLink;
use App\Services\Salary\SalaryNets;
use Illuminate\Support\Facades\DB;

/** Kullanıcının ekranda görüp onayladığı neti düzenli gelire yazar (ADR 0101). Kaydedilmiş gelirlere dokunmaz. */
class ApplySalary
{
    public function __construct(private SaveRecurringRule $save) {}

    public function handle(SalaryLink $link, string $on, string $amount): void
    {
        DB::transaction(function () use ($link, $on, $amount) {
            // Zamanlayıcı kuralı ilerletmiş ya da maaş başka sekmede değişmiş olabilir: yalnızca görülen gün ve tutar yazılır.
            $rule = $link->rule()->lockForUpdate()->firstOrFail();
            if ($rule->isPaused() || $rule->next_run_on?->toDateString() !== $on || SalaryNets::of($link->user_id)?->changed($rule, $rule->next_run_on) !== Money::parseMinor($amount)) {
                throw new DomainConflict('salary_changed', __('salary.link.stale'));
            }
            $this->save->update($rule, ['amount' => $amount]);
        }, attempts: 3);
    }
}

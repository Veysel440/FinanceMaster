<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\RecurringRule;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bir kuralın bugüne kadar vadesi gelmiş tekrarlarını işlem olarak yazar.
 * Sunucu birkaç gün kapalı kaldıysa kaçan tekrarlar da (sırayla) yazılır.
 *
 * Kural satırı kilitlenir ve (kural, tekrar tarihi) çifti tekildir: aynı
 * anda iki zamanlayıcı çalışsa da bir tekrar iki kez yazılmaz.
 */
class GenerateRecurringTransactions
{
    /** Tek çalıştırmada bir kural için en fazla bu kadar tekrar (başıboş döngüye karşı). */
    public const MAX_PER_RUN = 500;

    public function __construct(private CreateTransaction $create) {}

    /** @return int Yazılan işlem sayısı. */
    public function handle(RecurringRule $rule, ?CarbonImmutable $today = null): int
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();

        return DB::transaction(function () use ($rule, $today) {
            $rule = RecurringRule::whereKey($rule->id)->lockForUpdate()->first();

            // Hesap arşivlendiyse kural bekler; hesap geri açılınca devam eder.
            if ($rule === null || $rule->isPaused() || ! Account::whereKey($rule->account_id)->active()->exists()) {
                return 0;
            }

            $created = 0;
            while ($rule->next_run_on !== null && $rule->next_run_on->lessThanOrEqualTo($today) && $created < self::MAX_PER_RUN) {
                $date = $rule->next_run_on->toDateString();

                $this->create->handle($rule->user_id, [
                    'account_id' => $rule->account_id,
                    'category_id' => $rule->category_id,
                    'type' => $rule->type,
                    'amount' => $rule->amount->toDecimal(),
                    'date' => $date,
                    'description' => $rule->description,
                    'recurring_rule_id' => $rule->id,
                    'recurring_occurrence_on' => $date,
                ]);

                $rule->occurrence_count++;
                $rule->save(); // next_run_on yeniden hesaplanır.
                $created++;
            }

            return $created;
        });
    }
}

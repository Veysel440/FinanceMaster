<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\Project;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bir kuralın bugüne kadar vadesi gelmiş tekrarlarını işlem olarak yazar.
 * Sunucu birkaç gün kapalı kaldıysa kaçan tekrarlar da (sırayla) yazılır.
 *
 * Tutarı değişen kuralda (fatura) işlem yazılmaz: tekrar, gerçek tutarı
 * girilene kadar bekleyenlere eklenir (ADR 0054).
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
            for ($n = 0; $n < self::MAX_PER_RUN && $rule->next_run_on !== null && $rule->next_run_on->lessThanOrEqualTo($today); $n++) {
                $date = $rule->next_run_on->toDateString();

                if ($rule->amount_varies) {
                    RecurringPending::firstOrCreate(['recurring_rule_id' => $rule->id, 'due_on' => $date], ['user_id' => $rule->user_id]);
                    $rule->occurrence_count++;
                    $rule->save();

                    continue;
                }
                $this->create->handle($rule->user_id, [
                    'account_id' => $rule->account_id,
                    'category_id' => $rule->category_id,
                    'type' => $rule->type,
                    'amount' => $rule->amount->toDecimal(),
                    'date' => $date,
                    'description' => $rule->description,
                    'recurring_rule_id' => $rule->id,
                    'recurring_occurrence_on' => $date,
                    'project_id' => Project::idFor($rule->project, $date),
                ]);

                $rule->occurrence_count++;
                $rule->save(); // next_run_on yeniden hesaplanır.
                $created++;
            }

            return $created;
        }, attempts: 3); // Ekstre içe aktarma hesabı önce kilitler: kilitlenme yeniden denenir.
    }
}

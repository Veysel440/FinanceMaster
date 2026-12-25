<?php

namespace App\Actions\Installments;

use App\Actions\Transactions\CreateTransaction;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bir planın bugüne kadar vadesi gelmiş taksitlerini gider işlemi olarak
 * yazar. Sunucu birkaç gün kapalı kaldıysa kaçan taksitler de sırayla
 * yazılır.
 *
 * Plan satırı kilitlenir ve (plan, taksit no) çifti tekildir: aynı anda iki
 * zamanlayıcı çalışsa da bir taksit iki kez yazılmaz.
 */
class PostDueInstallments
{
    public function __construct(private CreateTransaction $create) {}

    /**
     * @param  bool  $all  Erken kapama: tarihi gelmemiş taksitler de $today tarihiyle yazılır.
     * @return int Yazılan taksit sayısı.
     */
    public function handle(InstallmentPlan $plan, ?CarbonImmutable $today = null, bool $all = false): int
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();

        return DB::transaction(function () use ($plan, $today, $all) {
            $plan = InstallmentPlan::with('category')->whereKey($plan->id)->lockForUpdate()->first();

            // Kart arşivlendiyse plan bekler; kart geri açılınca devam eder.
            // Kartın hâlâ planın sahibine ait olduğu da denetlenir.
            if ($plan === null || ! $plan->isActive()
                || ! Account::whereKey($plan->account_id)->where('user_id', $plan->user_id)->active()->exists()) {
                return 0;
            }

            // Sıradaki tarih bellekte ilerletilir; plan sonda bir kez kaydedilir.
            // Hepsi tek işlemdedir: bir taksit hata verirse hiçbiri yazılmaz.
            $schedule = $plan->schedule();
            $number = $plan->posted_count;
            $next = $plan->next_charge_on;
            while ($next !== null && ($all || $next->lessThanOrEqualTo($today))) {
                $number++;
                $date = $all && $next->greaterThan($today) ? $today : $next;

                $this->create->handle($plan->user_id, [
                    'account_id' => $plan->account_id,
                    'category_id' => $plan->category_id,
                    'type' => 'expense',
                    'amount' => $schedule->amount($number)->toDecimal(),
                    'date' => $date->toDateString(),
                    'description' => $plan->installmentDescription($number),
                    'installment_plan_id' => $plan->id,
                    'installment_number' => $number,
                ]);

                $next = $number < $plan->installment_count ? $schedule->date($number + 1) : null;
            }

            $posted = $number - $plan->posted_count;
            if ($posted > 0) {
                $plan->posted_count = $number;
                $plan->save(); // next_charge_on ve durum yeniden hesaplanır; son taksitte null olur.
            }

            return $posted;
        }, attempts: 3); // İçe aktarma bütçeleri başka sırayla kilitleyebilir: kilitlenme yeniden denenir.
    }
}

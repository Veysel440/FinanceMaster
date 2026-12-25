<?php

namespace App\Actions\Installments;

use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\DeletionReason;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taksitli alışverişi açar, erken kapatır, iptal eder ya da siler.
 * Her değişiklik denetim kaydına yazılır.
 */
class SaveInstallmentPlan
{
    public function __construct(
        private AuditLogger $audit,
        private PostDueInstallments $post,
        private DeleteTransaction $deleteTransaction,
    ) {}

    /**
     * Alışveriş günü bugün ya da geçmişteyse vadesi gelmiş taksitler hemen
     * yazılır. `already_charged`: plan açılmadan önce ekstreye yansımış ve
     * kullanıcının zaten kaydettiği taksit sayısı; bunlar yeniden yazılmaz.
     *
     * @param  array{account_id: int, category_id: int, amount: string|int|float, installment_count: int, purchase_date: string, description?: string|null, already_charged?: int|null}  $data
     */
    public function create(int $userId, array $data, ?CarbonImmutable $today = null): InstallmentPlan
    {
        $plan = DB::transaction(function () use ($userId, $data) {
            $card = Account::whereKey($data['account_id'])->where('user_id', $userId)->lockForUpdate()->first();
            if ($card === null || ! $card->isCreditCard() || $card->isArchived()) {
                throw ValidationException::withMessages(['account_id' => __('errors.installment.card')]);
            }
            // İstek katmanı da denetler; eylem başka yoldan çağrılsa bile başkasının kategorisi kullanılamaz.
            $categoryOk = Category::whereKey($data['category_id'])
                ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))
                ->exists();
            if (! $categoryOk) {
                throw ValidationException::withMessages(['category_id' => __('errors.installment.category')]);
            }
            // Özet, takvim ve tahmin her istekte aktif planları gezer: sayı sınırlıdır.
            if (InstallmentPlan::where('user_id', $userId)->where('status', InstallmentPlan::ACTIVE)->count() >= InstallmentPlan::MAX_ACTIVE_PER_USER) {
                throw ValidationException::withMessages(['account_id' => __('errors.installment.limit', ['max' => InstallmentPlan::MAX_ACTIVE_PER_USER])]);
            }

            $purchase = CarbonImmutable::parse($data['purchase_date'])->startOfDay();
            $total = Money::of($data['amount'], Currency::from($card->currency));
            $count = (int) $data['installment_count'];
            if ($total->minor < $count) {
                throw ValidationException::withMessages(['amount' => __('errors.installment.tooSmall')]);
            }

            $cycle = $card->statementCycle();
            $anchor = $cycle?->closingFor($purchase);
            $plan = InstallmentPlan::create([
                'user_id' => $userId,
                'account_id' => $card->id,
                'category_id' => (int) $data['category_id'],
                'description' => $data['description'] ?? null,
                'total' => $total,
                'installment_count' => $count,
                'purchase_date' => $purchase,
                'anchor_on' => $anchor,
                'anchor_day' => $anchor === null ? null : $cycle->ruleAt($anchor)->statementDay,
                'posted_count' => min((int) ($data['already_charged'] ?? 0), $count - 1),
                'status' => InstallmentPlan::ACTIVE,
            ]);
            $this->audit->created('installment_plan', $plan);

            return $plan;
        });

        $this->post->handle($plan, $today);

        return $plan->refresh();
    }

    /**
     * Erken kapama: kalan taksitlerin hepsi bugün yazılır, plan tamamlanır.
     */
    public function close(InstallmentPlan $plan, ?CarbonImmutable $today = null): InstallmentPlan
    {
        DB::transaction(function () use ($plan, $today) {
            $locked = $this->lockActive($plan);
            if (! Account::whereKey($locked->account_id)->active()->exists()) {
                throw ValidationException::withMessages(['plan' => __('errors.installment.archivedCard')]);
            }
            $before = $this->audit->snapshot($locked);

            $this->post->handle($locked, $today, all: true);

            $locked->refresh();
            $this->audit->updated('installment_plan', $locked, $before, 'installment_plan.closed');
        }, attempts: 3); // İçteki kayıt bu işlemin parçasıdır; kilitlenmeyi ancak en dıştaki yeniden deneyebilir.

        return $plan->refresh();
    }

    /**
     * İptal ya da iade: henüz yazılmamış taksitler yazılmaz. Yazılmış
     * taksitler yerinde kalır (iade tutarı gelir olarak girilebilir).
     */
    public function cancel(InstallmentPlan $plan): InstallmentPlan
    {
        DB::transaction(function () use ($plan) {
            $locked = $this->lockActive($plan);
            $before = $this->audit->snapshot($locked);

            $locked->status = InstallmentPlan::CANCELLED;
            $locked->save();

            $this->audit->updated('installment_plan', $locked, $before, 'installment_plan.cancelled');
        });

        return $plan->refresh();
    }

    /** Yanlış girilen plan: planı ve yazılmış bütün taksit işlemlerini siler. */
    public function delete(InstallmentPlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            $locked = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);

            foreach ($locked->transactions()->get() as $transaction) {
                $this->deleteTransaction->handle($transaction, DeletionReason::InstallmentPlan);
            }
            $locked->delete();

            $this->audit->deleted('installment_plan', $locked, $before);
        });
    }

    private function lockActive(InstallmentPlan $plan): InstallmentPlan
    {
        $locked = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isActive()) {
            throw ValidationException::withMessages(['plan' => __('errors.installment.inactive')]);
        }

        return $locked;
    }
}

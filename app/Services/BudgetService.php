<?php

namespace App\Services;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BudgetService
{
    /** Uyarı eşikleri (yüzde). Her eşik bir bütçe için en fazla bir kez kaydedilir. */
    public const THRESHOLDS = [80, 100];

    public function __construct(
        protected BudgetRepositoryInterface $budgetRepository,
        protected FinancialLogger $financialLogger,
        protected AuditLogger $audit,
    ) {}

    /** @return Collection<int, Budget> */
    public function getUserBudgets(): Collection
    {
        return $this->budgetRepository->getByUserId(Auth::id());
    }

    public function createBudget(array $data): Budget
    {
        $data['user_id'] = Auth::id();

        return DB::transaction(function () use ($data) {
            $budget = $this->budgetRepository->create($data);
            $this->audit->created('budget', $budget);

            return $budget;
        });
    }

    /**
     * Bir ayın bütçelerini başka aya kopyalar; hedef ayda zaten bütçesi olan
     * kategoriler atlanır. Tekrar çalıştırmak güvenlidir (idempotent): ikinci
     * çağrı 0 döner. Eşzamanlı iki kopyalamada benzersiz anahtar (kullanıcı,
     * kategori, ay) çakışanı düşürür; o satır sessizce atlanır.
     *
     * @return int Oluşturulan bütçe sayısı.
     */
    public function copyMonth(int $userId, string $fromMonth, string $toMonth): int
    {
        $taken = Budget::where('user_id', $userId)->whereDate('month', $toMonth)->pluck('category_id')->all();
        $sources = Budget::where('user_id', $userId)->whereDate('month', $fromMonth)
            ->whereNotIn('category_id', $taken)->orderBy('id')->get();

        $created = 0;
        foreach ($sources as $source) {
            try {
                DB::transaction(function () use ($source, $userId, $toMonth) {
                    $budget = new Budget(['user_id' => $userId, 'category_id' => $source->category_id, 'month' => $toMonth]);
                    // Para birimi kaynağınkiyle aynı kalır (Money ataması ikisini birlikte yazar).
                    $budget->amount = $source->amount;
                    $budget->save();
                    $this->audit->created('budget', $budget);
                });
                $created++;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $created;
    }

    public function getBudget(int $id): ?Budget
    {
        return $this->budgetRepository->findForUser(Auth::id(), $id);
    }

    public function updateBudget(Budget $budget, array $data): bool
    {
        return DB::transaction(function () use ($budget, $data) {
            $before = $this->audit->snapshot($budget);
            $updated = $this->budgetRepository->update($budget, $data);

            // Limit veya ay değiştiyse eşikler yeni duruma göre yeniden bildirilebilir.
            if ($updated && $budget->wasChanged(['amount_minor', 'month', 'category_id'])) {
                $budget->alerts()->delete();
            }
            $this->audit->updated('budget', $budget, $before);

            return $updated;
        });
    }

    public function deleteBudget(Budget $budget): bool
    {
        return DB::transaction(function () use ($budget) {
            $before = $this->audit->snapshot($budget);
            $deleted = $this->budgetRepository->delete($budget);
            $this->audit->deleted('budget', $budget, $before);

            return $deleted;
        });
    }

    /**
     * Bütçenin harcama durumu. Yan etkisizdir; GET istekleri bunu kullanır.
     * Yalnızca bütçenin para birimindeki giderler sayılır.
     *
     * @return array{status: 'ok'|'exceeded', spent: string, remaining: string, percent: string, message: string}
     */
    public function statusFor(Budget $budget): array
    {
        [$spent, $limit] = $this->spentAndLimit($budget);

        return $this->status($spent, $limit);
    }

    /**
     * Liste için durumlar: bütçe sayısından bağımsız olarak tek toplam sorgusu.
     * Her bütçenin `status` alanını doldurur.
     *
     * @param  Collection<int, Budget>  $budgets
     * @return Collection<int, Budget>
     */
    public function withStatuses(Collection $budgets): Collection
    {
        if ($budgets->isEmpty()) {
            return $budgets;
        }

        $spent = $this->budgetRepository->getSpentMinorForBudgets((int) $budgets->first()->user_id, $budgets);

        return $budgets->each(function (Budget $budget) use ($spent) {
            $limit = $budget->amount;
            $budget->status = $this->status(Money::ofMinor($spent[$budget->id] ?? 0, $limit->currency), $limit);
        });
    }

    /** @return array{status: 'ok'|'exceeded', spent: string, remaining: string, percent: string, message: string} */
    private function status(Money $spent, Money $limit): array
    {
        $remaining = $limit->minus($spent);
        $exceeded = $remaining->isNegative();

        return [
            'status' => $exceeded ? 'exceeded' : 'ok',
            'spent' => $spent->toDecimal(),
            'remaining' => $remaining->toDecimal(),
            'percent' => $spent->percentOf($limit),
            'message' => $exceeded ? 'Bütçe limitiniz aşıldı!' : 'Bütçe limitinizde.',
        ];
    }

    /** Kontrolcüler için kimlik ile durum sorgusu. */
    public function checkBudgetStatus(int $budgetId): array
    {
        $budget = $this->getBudget($budgetId);

        return $budget
            ? $this->statusFor($budget)
            : ['status' => 'error', 'message' => 'Bütçe bulunamadı.'];
    }

    /**
     * Bir gider kaydedildikten sonra aynı kategori ve aydaki bütçede yeni geçilen
     * eşikleri outbox'a (budget_alerts) "pending" olarak yazar. Bildirim burada
     * gönderilmez: çağıranın veritabanı işlemi commit edilince BudgetAlertRelay
     * gönderir. Böylece geri alınan bir gider için uyarı gitmez.
     *
     * @param  list<int>  $splitCategories  İşlemden pay ayrılan kategoriler; bütçeleri de denetlenir.
     * @return list<int> Oluşturulan pending uyarıların kimlikleri.
     */
    public function recordCrossedThresholds(Transaction $transaction, array $splitCategories = []): array
    {
        if ($transaction->type !== 'expense') {
            return [];
        }

        $month = $transaction->date->format('Y-m');

        $budgets = Budget::where('user_id', $transaction->user_id)
            ->whereIn('category_id', [$transaction->category_id, ...$splitCategories])
            ->where('currency', $transaction->currency)
            ->orderBy('id')
            ->get()
            ->filter(fn (Budget $b) => $b->month->format('Y-m') === $month);

        $pending = [];
        foreach ($budgets as $budget) {
            if ($id = $this->recordFor($budget)) {
                $pending[] = $id;
            }
        }

        return $pending;
    }

    /**
     * Toplu yazımdan (içe aktarma) sonra: etkilenen her (kategori, ay)
     * bütçesi bir kez eşik kararından geçer. Kilitler bütçe kimliği sırasıyla
     * alınır; eşzamanlı iki toplu yazım aynı bütçeleri aynı sırada kilitler
     * ve birbirini kilitlemez (deadlock olmaz).
     *
     * @param  list<array{0: int, 1: string}>  $categoryMonths  [kategori, "Y-m-01"]
     * @return list<int> Oluşturulan pending uyarıların kimlikleri.
     */
    public function recordCrossedThresholdsFor(int $userId, Currency $currency, array $categoryMonths): array
    {
        if ($categoryMonths === []) {
            return [];
        }
        $wanted = [];
        foreach ($categoryMonths as [$categoryId, $month]) {
            $wanted[$categoryId.'|'.substr($month, 0, 7)] = true;
        }

        $budgets = Budget::where('user_id', $userId)
            ->where('currency', $currency->value)
            ->whereIn('category_id', array_values(array_unique(array_column($categoryMonths, 0))))
            ->whereIn('month', array_values(array_unique(array_column($categoryMonths, 1))))
            ->orderBy('id')
            ->get()
            ->filter(fn (Budget $b) => isset($wanted[$b->category_id.'|'.$b->month->format('Y-m')]));

        $pending = [];
        foreach ($budgets as $budget) {
            if ($id = $this->recordFor($budget)) {
                $pending[] = $id;
            }
        }

        return $pending;
    }

    private function recordFor(Budget $budget): ?int
    {
        // Aynı bütçeye eşzamanlı iki gider: satır kilidi ikinciyi bekletir,
        // ikinci istek birincinin kaydettiği eşikleri görür.
        Budget::whereKey($budget->id)->lockForUpdate()->first();

        [$spent, $limit] = $this->spentAndLimit($budget);
        $percent = $spent->percentOf($limit);

        $crossed = array_values(array_filter(
            self::THRESHOLDS,
            fn (int $t) => bccomp($percent, (string) $t, 2) >= 0
        ));
        $pending = array_values(array_diff($crossed, $budget->alerts()->pluck('threshold')->all()));

        if ($pending === []) {
            return null;
        }

        // Geçilen tüm eşikler kaydedilir ama yalnızca en yükseği bildirilir:
        // tek işlemle %100'ü aşan kullanıcı ayrıca %80 uyarısı almaz.
        $highest = max($pending);
        $notifyId = null;
        foreach ($pending as $threshold) {
            $alert = BudgetAlert::create([
                'budget_id' => $budget->id,
                'threshold' => $threshold,
                'status' => $threshold === $highest ? BudgetAlert::PENDING : BudgetAlert::SKIPPED,
                'spent_minor' => $spent->minor,
                'limit_minor' => $limit->minor,
                'currency' => $limit->currency->value,
            ]);
            if ($threshold === $highest) {
                $notifyId = $alert->id;
            }
        }

        if ($spent->compare($limit) > 0) {
            $this->financialLogger->budgetExceeded($budget->user_id, $budget->id, $limit->toDecimal(), $spent->toDecimal(), $percent);
        }

        return $notifyId;
    }

    /** @return array{0: Money, 1: Money} [harcanan, limit] */
    private function spentAndLimit(Budget $budget): array
    {
        $limit = $budget->amount;
        $spent = Money::ofMinor(
            $this->budgetRepository->getSpentMinor($budget->user_id, $budget->category_id, $budget->month, $limit->currency->value),
            $limit->currency,
        );

        return [$spent, $limit];
    }
}

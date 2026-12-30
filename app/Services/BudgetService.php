<?php

namespace App\Services;

use App\Domain\Budget\BudgetPeriods;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetRollover;
use App\Models\Transaction;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\Rollovers;
use App\Services\Insights\BudgetPace;
use App\Support\BusinessDate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as Rules;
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
        protected BudgetCalendar $calendar,
        protected Rollovers $rollovers,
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
            $this->carriedChanged((int) $budget->user_id, [(int) $budget->category_id], $budget->month->format('Y-m'));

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
        $copied = [];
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
                $copied[] = (int) $source->category_id;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        $this->carriedChanged($userId, $copied, substr($toMonth, 0, 7));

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
            [$category, $month] = [(int) $budget->category_id, $budget->month->format('Y-m')];
            $updated = $this->budgetRepository->update($budget, $data);

            // Limit veya ay değiştiyse eşikler yeni duruma göre yeniden bildirilebilir.
            if ($updated && $budget->wasChanged(['amount_minor', 'month', 'category_id'])) {
                $budget->alerts()->delete();
                $this->carriedChanged((int) $budget->user_id, [$category, (int) $budget->category_id], min($month, $budget->month->format('Y-m')));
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
            $this->carriedChanged((int) $budget->user_id, [(int) $budget->category_id], $budget->month->format('Y-m'));

            return $deleted;
        });
    }

    /**
     * Bütçenin harcama durumu; `period`, `carry` ve `pace` alanlarını da doldurur. Veri değiştirmez; GET istekleri bunu kullanır.
     * Yalnızca bütçenin para birimindeki giderler sayılır; sınıra önceki dönemlerden devreden eklenir (ADR 0041).
     *
     * @return array{status: 'ok'|'exceeded', spent: string, remaining: string, percent: string, message: string}
     */
    public function statusFor(Budget $budget): array
    {
        $periods = $this->calendar->for((int) $budget->user_id);
        [$spent, $limit] = $this->spentAndLimit($budget, $periods);
        $budget->period = $this->range($periods, $budget);
        $budget->pace = $this->paces([$budget], $periods, [$budget->id => $spent->minor])[$budget->id] ?? null;

        return $this->status($spent, $limit);
    }

    /**
     * Liste için durumlar: bütçe sayısından bağımsız olarak tek toplam sorgusu.
     * Her bütçenin `status`, `period`, `carry` ve `pace` alanlarını doldurur.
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

        $periods = $this->calendar->for((int) $budgets->first()->user_id);
        $carries = $this->rollovers->carries((int) $budgets->first()->user_id, $budgets, $periods, $spent);

        $budgets->each(function (Budget $budget) use ($spent, $periods, $carries) {
            $budget->carry = $carries[$budget->id] ?? null;
            $budget->period = $this->range($periods, $budget);
            $limit = self::available($budget);
            $budget->status = $this->status(Money::ofMinor($spent[$budget->id] ?? 0, $limit->currency), $limit);
        });
        $paces = $this->paces($budgets->all(), $periods, $spent);

        return $budgets->each(function (Budget $budget) use ($paces) {
            $budget->pace = $paces[$budget->id] ?? null;
        });
    }

    /**
     * Süren dönemdeki bütçelerin gidişi; başka dönemin bütçesi sonuçta yer almaz.
     *
     * @param  array<Budget>  $budgets  `carry` alanı dolu.
     * @param  array<int, int>  $spent
     * @return array<int, array{projected: int, daily_left: int, upcoming: int, fast: bool}>
     */
    private function paces(array $budgets, BudgetPeriods $periods, array $spent): array
    {
        $today = BusinessDate::today();
        $current = $periods->containing($today);
        $running = array_filter($budgets, fn (Budget $b) => $b->month->format('Y-m') === $current->month);
        if ($running === []) {
            return [];
        }
        $upcoming = $this->budgetRepository->getSpentMinorForBudgets((int) reset($running)->user_id, $running, $today->toDateString());

        $paces = [];
        foreach ($running as $budget) {
            $pace = BudgetPace::of($spent[$budget->id] ?? 0, self::available($budget)->minor, $current->start, $today, $current->end, $upcoming[$budget->id] ?? 0);
            $paces[$budget->id] = ['projected' => (int) $pace['projected'], 'daily_left' => (int) $pace['dailyLeft'], 'upcoming' => $pace['upcoming'], 'fast' => $pace['state'] === 'pace'];
        }

        return $paces;
    }

    /** @return array{start: string, end: string} */
    private function range(BudgetPeriods $periods, Budget $budget): array
    {
        $period = $periods->of($budget->month->format('Y-m'));

        return ['start' => $period->start->toDateString(), 'end' => $period->end->toDateString()];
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
            'percent' => self::percent($spent, $limit),
            'message' => $exceeded ? __('Bütçe limitiniz aşıldı!') : __('Bütçe limitinizde.'),
        ];
    }

    /** Kontrolcüler için kimlik ile durum sorgusu. */
    public function checkBudgetStatus(int $budgetId): array
    {
        $budget = $this->getBudget($budgetId);

        return $budget
            ? $this->statusFor($budget)
            : ['status' => 'error', 'message' => __('Bütçe bulunamadı.')];
    }

    /**
     * Bir gider kaydedildikten sonra aynı kategori ve dönemdeki bütçede yeni geçilen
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

        $date = $transaction->date->toDateString();

        return $this->recordCrossedThresholdsFor(
            (int) $transaction->user_id,
            Currency::from($transaction->currency),
            array_map(fn (int $categoryId) => [$categoryId, $date], [(int) $transaction->category_id, ...$splitCategories]),
        );
    }

    /**
     * Toplu yazımdan (içe aktarma, kural) sonra: etkilenen her (kategori, dönem)
     * bütçesi bir kez eşik kararından geçer. Kilitler bütçe kimliği sırasıyla
     * alınır; eşzamanlı iki toplu yazım aynı bütçeleri aynı sırada kilitler
     * ve birbirini kilitlemez (deadlock olmaz).
     *
     * @param  list<array{0: int, 1: string}>  $spending  [kategori, giderin tarihi "Y-m-d"]
     * @return list<int> Oluşturulan pending uyarıların kimlikleri.
     */
    public function recordCrossedThresholdsFor(int $userId, Currency $currency, array $spending): array
    {
        if ($spending === []) {
            return [];
        }
        $periods = $this->calendar->for($userId);
        $rules = $this->rollovers->rules($userId, array_column($spending, 0));
        $current = $periods->containing(BusinessDate::today())->month;
        $wanted = $categories = $months = [];
        foreach ($spending as [$categoryId, $date]) {
            $month = $periods->monthOf($date);
            $wanted[$categoryId.'|'.$month] = true;
            $categories[$categoryId] = $categoryId;
            $months[$month] = $month.'-01';
            // Geçmişe yazılan gider, devreden kategoride bugünkü sınırı da daraltır.
            if ($month < $current && $rules->has($categoryId)) {
                $wanted[$categoryId.'|'.$current] = true;
                $months[$current] = $current.'-01';
            }
        }

        $budgets = Budget::where('user_id', $userId)
            ->where('currency', $currency->value)
            ->whereIn('category_id', array_values($categories))
            ->whereIn('month', array_values($months))
            ->orderBy('id')
            ->get()
            ->filter(fn (Budget $b) => isset($wanted[$b->category_id.'|'.$b->month->format('Y-m')]));

        $pending = [];
        foreach ($budgets as $budget) {
            if ($id = $this->recordFor($budget, $periods, $rules)) {
                $pending[] = $id;
            }
        }

        return $pending;
    }

    /** @param  Rules<int, BudgetRollover>  $rules */
    private function recordFor(Budget $budget, BudgetPeriods $periods, Rules $rules): ?int
    {
        // Aynı bütçeye eşzamanlı iki gider: satır kilidi ikinciyi bekletir,
        // ikinci istek birincinin kaydettiği eşikleri görür.
        Budget::whereKey($budget->id)->lockForUpdate()->first();

        [$spent, $limit] = $this->spentAndLimit($budget, $periods, $rules);
        $percent = self::percent($spent, $limit);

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
            $this->financialLogger->budgetExceeded($budget->user_id, $budget->id, $percent);
        }

        return $notifyId;
    }

    /**
     * `carry` alanını da doldurur.
     *
     * @param  Rules<int, BudgetRollover>|null  $rules
     * @return array{0: Money, 1: Money} [harcanan, devir dahil sınır]
     */
    private function spentAndLimit(Budget $budget, BudgetPeriods $periods, ?Rules $rules = null): array
    {
        $budget->carry = $this->rollovers->carries((int) $budget->user_id, [$budget], $periods, rules: $rules)[$budget->id] ?? null;
        $limit = self::available($budget);
        $spent = Money::ofMinor(
            $this->budgetRepository->getSpentMinor($budget->user_id, $budget->category_id, $budget->month, $limit->currency->value, $periods),
            $limit->currency,
        );

        return [$spent, $limit];
    }

    /** Devir dahil sınır. Büyük bir aşım devrettiyse eksi olabilir. */
    private static function available(Budget $budget): Money
    {
        return Money::ofMinor($budget->amount->minor + ($budget->carry->minor ?? 0), $budget->amount->currency);
    }

    /** Devir sınırı tüketmişse oran tanımsızdır; aşılmış bütçe %100 sayılır. */
    private static function percent(Money $spent, Money $limit): string
    {
        return $limit->minor <= 0 && $spent->compare($limit) > 0 ? '100.00' : ($spent->isNegative() ? '0.00' : $spent->percentOf($limit));
    }

    /**
     * Kapanmış dönemin bütçesi değişti: açık dönemlerin devri de değişti.
     *
     * @param  list<int>  $categoryIds
     */
    private function carriedChanged(int $userId, array $categoryIds, string $month): void
    {
        $this->rollovers->forgetAlerts($userId, $categoryIds, $this->calendar->for($userId), $month);
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Actions\Budget\ChangeBudgetPeriod;
use App\Actions\Budget\ChangeBudgetRollover;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreBudgetForm;
use App\Http\Requests\Web\UpdateBudgetForm;
use App\Http\Requests\Web\UpdateBudgetPeriodForm;
use App\Http\Requests\Web\UpdateBudgetRolloverForm;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\PaydayDetector;
use App\Services\Budget\PeriodTotals;
use App\Services\Budget\Rollovers;
use App\Services\BudgetService;
use App\Services\CategoryService;
use App\Services\Insights\BudgetPace;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Collator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Bütçeler, dönem dönem. Dönemin adı olan ay adreste (?ay=YYYY-MM); geçersiz
 * ay içinde bulunulan döneme düşer. Dönem varsayılan olarak takvim ayıdır;
 * kullanıcı maaş gününden başlatabilir (ADR 0039).
 * Harcamalar ay için tek toplam sorgusundan gelir, bütçe sayısından bağımsız.
 */
class BudgetController extends Controller
{
    public function __construct(
        private BudgetService $budgets,
        private BudgetRepositoryInterface $repository,
        private CategoryService $categories,
        private BudgetCalendar $calendar,
        private Rollovers $rollovers,
    ) {}

    public function index(Request $request, PaydayDetector $detector, PeriodTotals $totals): View
    {
        $userId = (int) $request->user()->id;
        $currency = (string) $request->user()->currency;
        $today = BusinessDate::today();
        $periods = $this->calendar->for($userId);
        $current = $periods->containing($today);
        $month = $this->month($request->query('ay')) ?? $this->month($current->month) ?? $today->startOfMonth();
        $period = $periods->of($month->format('Y-m'));

        $items = Budget::with('category:id,name')
            ->where('user_id', $userId)
            ->whereDate('month', $month->toDateString())
            ->get();
        $spent = $this->repository->getSpentMinorForBudgets($userId, $items);
        $upcoming = $period->month === $current->month ? $this->repository->getSpentMinorForBudgets($userId, $items, $today->toDateString()) : [];
        $carries = $this->rollovers->carries($userId, $items, $periods, $spent);
        $collator = new Collator(app()->getLocale());
        $rows = $items
            ->map(fn (Budget $b) => [
                'budget' => $b,
                'name' => (string) ($b->category->name ?? __('budgets.list.budgetFallback')),
                'currency' => $b->amount->currency->value,
                'carry' => $carries[$b->id] ?? null,
                // Sınıra önceki dönemlerden devreden eklenir (ADR 0041).
                'pace' => BudgetPace::of($spent[$b->id] ?? 0, $b->amount->minor + ($carries[$b->id]->minor ?? 0), $period->start, $today, $period->end, $upcoming[$b->id] ?? 0),
            ])
            ->sort(fn ($a, $b) => $b['pace']['percent'] <=> $a['pace']['percent'] ?: $collator->compare($a['name'], $b['name']))
            ->values();

        $previous = $month->subMonth();
        $budgeted = $items->pluck('category_id')->all();
        $copyable = Budget::where('user_id', $userId)->whereDate('month', $previous->toDateString())
            ->whereNotIn('category_id', $budgeted)->count();

        $editing = null;
        if ($request->filled('duzenle')) {
            $editing = $items->firstWhere('id', $request->integer('duzenle'));
        }

        $categories = $this->categories->getUserCategories()
            ->reject(fn ($c) => in_array($c->id, $budgeted, true) && $c->id !== $editing?->category_id)
            ->sort(fn ($a, $b) => $collator->compare($a->name, $b->name))
            ->values();

        return view('budgets.index', [
            'month' => $month,
            'today' => $today,
            'rows' => $rows,
            'previous' => $previous,
            'next' => $month->addMonth(),
            'copyable' => $copyable,
            'editing' => $editing,
            'rollover' => $editing === null ? null : $this->rollovers->rules($userId, [(int) $editing->category_id])->first(),
            // Bu dönemde bütçesi olmayan kategoride kural kalmış olabilir; buradan kaldırılır.
            'idleRules' => BudgetRollover::with('category:id,name')->where('user_id', $userId)->whereNotIn('category_id', $budgeted)->orderBy('category_id')->get(),
            'categories' => $categories,
            'currency' => $currency,
            'periods' => $periods,
            'period' => $period,
            'isCurrent' => $period->month === $current->month,
            // Takvim ayında aynı toplamlar zaten Genel Bakış'tadır.
            'totals' => $periods->isCalendar() ? null : $totals->for($userId, $currency, $period),
            'suggested' => $periods->isCalendar() ? $this->suggestion($detector->detect($userId, $currency, $today)) : null,
        ]);
    }

    public function store(StoreBudgetForm $request): RedirectResponse
    {
        try {
            $budget = $this->budgets->createBudget($request->validatedWithMonth());
        } catch (UniqueConstraintViolationException) {
            // Doğrulamayla kayıt arasında aynı bütçe başka sekmeden açıldı.
            return back()->withInput()->withErrors(['month' => __('web.budgets.duplicate')]);
        }

        return redirect()->route('budgets.index', ['ay' => $budget->month->format('Y-m')])->with('status', __('budgets.toast.created'));
    }

    public function update(UpdateBudgetForm $request, int $budget): RedirectResponse
    {
        $model = $this->find($budget);
        Gate::authorize('update', $model);

        try {
            $this->budgets->updateBudget($model, $request->validatedWithMonth());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['month' => __('web.budgets.duplicate')]);
        }

        return redirect()->route('budgets.index', ['ay' => $model->month->format('Y-m')])->with('status', __('budgets.toast.updated'));
    }

    public function destroy(int $budget): RedirectResponse
    {
        $model = $this->find($budget);
        Gate::authorize('delete', $model);
        $month = $model->month->format('Y-m');
        $this->budgets->deleteBudget($model);

        return redirect()->route('budgets.index', ['ay' => $month])->with('status', __('budgets.toast.deleted'));
    }

    /** Önceki ayın bütçelerini bu aya kopyalar; zaten olanlara dokunmaz. */
    public function copy(Request $request): RedirectResponse
    {
        $month = $this->month($request->input('ay'));
        if ($month === null) {
            return back()->withErrors(['form' => __('web.budgets.badMonth')]);
        }

        $count = $this->budgets->copyMonth((int) $request->user()->id, $month->subMonth()->toDateString(), $month->toDateString());

        return redirect()->route('budgets.index', ['ay' => $month->format('Y-m')])
            ->with('status', trans_choice('web.budgets.copied', $count, ['count' => $count]));
    }

    /** Dönem kuralı: maaş günü ve tatile gelirse ne olacağı. */
    public function period(UpdateBudgetPeriodForm $request, ChangeBudgetPeriod $change): RedirectResponse
    {
        $changed = $change->rule((int) $request->user()->id, $request->integer('budget_start_day'), (string) $request->validated('budget_start_shift'));

        return redirect()->route('budgets.index')->with('status', __($changed ? 'budgets.period.saved' : 'web.settings.unchanged'));
    }

    /** Tek bir dönemin başlangıcı: maaş o ay erken ya da geç yattı. Boş tarih kurala döner. */
    public function movePeriod(Request $request, string $month, ChangeBudgetPeriod $change): RedirectResponse
    {
        $data = $request->validate(['starts_on' => ['present', 'nullable', 'date_format:Y-m-d']], attributes: ['starts_on' => __('budgets.period.startsOn')]);
        $change->move((int) $request->user()->id, $month, $data['starts_on']);

        return redirect()->route('budgets.index', ['ay' => $month])->with('status', __('budgets.period.moved'));
    }

    /** Kategorinin kalanı sonraki döneme geçsin mi (ADR 0041). */
    public function rollover(UpdateBudgetRolloverForm $request, int $budget, ChangeBudgetRollover $change): RedirectResponse
    {
        $model = $this->find($budget);
        Gate::authorize('update', $model);
        $changed = $change->set($model, $request->rollover());

        return redirect()->route('budgets.index', ['ay' => $model->month->format('Y-m')])
            ->with('status', __($changed ? 'budgets.rollover.saved' : 'web.settings.unchanged'));
    }

    /** Bütçesi silinmiş kategorideki devir kuralını kaldırır. */
    public function removeRollover(Request $request, int $category, ChangeBudgetRollover $change): RedirectResponse
    {
        abort_unless($change->remove((int) $request->user()->id, $category), 404);

        return back()->with('status', __('budgets.rollover.removed'));
    }

    /**
     * Takvim ayıyla aynı öneri gösterilmez.
     *
     * @param  array{day: int, shift: string, payments: int}|null  $rule
     * @return array{day: int, shift: string, payments: int}|null
     */
    private function suggestion(?array $rule): ?array
    {
        return $rule !== null && ($rule['day'] !== 1 || $rule['shift'] !== 'none') ? $rule : null;
    }

    /** Kesin "YYYY-MM"; 2000–2100 dışı ya da biçimsiz değer null. */
    private function month(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) !== 1) {
            return null;
        }
        $year = (int) $m[1];
        if ($year < 2000 || $year > 2100) {
            return null;
        }

        return CarbonImmutable::create($year, (int) $m[2], 1, 0, 0, 0, (string) config('app.timezone', 'UTC'));
    }

    private function find(int $id): Budget
    {
        return $this->budgets->getBudget($id) ?? abort(404);
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreBudgetForm;
use App\Http\Requests\Web\UpdateBudgetForm;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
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
 * Bütçeler, ay ay. Ay adreste (?ay=YYYY-MM); geçersiz ay bu aya düşer.
 * Harcamalar ay için tek toplam sorgusundan gelir, bütçe sayısından bağımsız.
 */
class BudgetController extends Controller
{
    public function __construct(
        private BudgetService $budgets,
        private BudgetRepositoryInterface $repository,
        private CategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $month = $this->month($request->query('ay')) ?? $today->startOfMonth();

        $items = Budget::with('category:id,name')
            ->where('user_id', $userId)
            ->whereDate('month', $month->toDateString())
            ->get();
        $spent = $this->repository->getSpentMinorForBudgets($userId, $items);
        $collator = new Collator(app()->getLocale());
        $rows = $items
            ->map(fn (Budget $b) => [
                'budget' => $b,
                'name' => (string) ($b->category->name ?? __('budgets.list.budgetFallback')),
                'currency' => $b->amount->currency->value,
                'pace' => BudgetPace::of($spent[$b->id] ?? 0, $b->amount->minor, $month, $today),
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
            'categories' => $categories,
            'currency' => (string) $request->user()->currency,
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

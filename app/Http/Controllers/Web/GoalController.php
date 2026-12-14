<?php

namespace App\Http\Controllers\Web;

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Goals\ReverseGoalAutosave;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveGoalAutosaveForm;
use App\Http\Requests\Web\StoreGoalContributionForm;
use App\Http\Requests\Web\StoreGoalForm;
use App\Http\Requests\Web\UpdateGoalForm;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Services\AccountService;
use App\Services\Goals\GoalAutosavePlans;
use App\Services\GoalService;
use App\Services\Insights\GoalForecast;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Hedefler: liste (açık ve arşiv) ve hedef sayfası (katkılar, otomatik
 * birikim, aylık çalışmalar). İş kuralları API ile aynı eylem ve
 * servislerdedir; alan çakışmaları (arşivlenmiş hedef, otomatik birikime bağlı
 * katkı…) sayfada form hatası olarak gösterilir, 409 sayfası açılmaz.
 */
class GoalController extends Controller
{
    public function __construct(
        private GoalService $goals,
        private AccountService $accounts,
    ) {}

    public function index(Request $request): View
    {
        $today = BusinessDate::today();
        $all = $this->goals->getUserGoals(includeArchived: true);
        [$archived, $active] = $all->partition(fn (Goal $g) => $g->archived_at !== null);

        $editing = $request->filled('duzenle') ? $active->firstWhere('id', $request->integer('duzenle')) : null;

        return view('goals.index', [
            'active' => $active->values(),
            'archived' => $archived->values(),
            'forecasts' => $active->mapWithKeys(fn (Goal $g) => [$g->id => $this->forecast($g, $today)])->all(),
            'editing' => $editing,
            'currency' => (string) $request->user()->currency,
            'today' => $today,
        ]);
    }

    public function show(Request $request, int $goal): View
    {
        $model = $this->find($goal);
        Gate::authorize('view', $model);
        $model->load('autosave');
        $today = BusinessDate::today();

        $runs = $model->autosaveRuns()->orderByDesc('period')->orderByDesc('id')->limit(24)->get();
        $runByContribution = $runs->whereNotNull('goal_contribution_id')->pluck('id', 'goal_contribution_id');
        $contributions = $model->contributions()->latest('date')->latest('id')->get();

        return view('goals.show', [
            'goal' => $model,
            'forecast' => $this->forecast($model, $today),
            'contributions' => $contributions,
            'runByContribution' => $runByContribution,
            'runs' => $runs,
            'accounts' => $this->accounts->listFor((int) $request->user()->id)
                ->filter(fn (Account $a) => ! $a->isCreditCard() && $a->currency === $model->currency)
                ->values(),
            'today' => $today,
        ]);
    }

    public function store(StoreGoalForm $request): RedirectResponse
    {
        $goal = $this->goals->createGoal($request->validated());

        return redirect()->route('goals.show', $goal->id)->with('status', __('goals.toast.created'));
    }

    public function update(UpdateGoalForm $request, int $goal): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);
        $this->goals->updateGoal($model, $request->validated());

        return redirect()->route('goals.index')->with('status', __('goals.toast.updated'));
    }

    public function destroy(int $goal): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('delete', $model);
        $result = $this->goals->removeGoal($model);

        return redirect()->route('goals.index')
            ->with('status', $result === 'archived' ? __('goals.toast.archived') : __('goals.toast.deleted'));
    }

    public function restore(int $goal): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);
        $this->goals->restoreGoal($model);

        return redirect()->route('goals.show', $model->id)->with('status', __('goals.toast.restored', ['name' => $model->title]));
    }

    public function contribute(StoreGoalContributionForm $request, int $goal, RecordGoalContribution $record): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);

        try {
            $record->add($model, $request->validated());
        } catch (DomainConflict $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        $key = str_starts_with((string) $request->validated('amount'), '-') ? 'goals.contribution.withdrawn' : 'goals.contribution.added';

        return redirect()->route('goals.show', $model->id)->with('status', __($key));
    }

    public function removeContribution(int $goal, int $contribution, RecordGoalContribution $record): RedirectResponse
    {
        $model = $this->find($goal);
        $item = GoalContribution::where('goal_id', $model->id)->find($contribution) ?? abort(404);
        Gate::authorize('update', $model);

        try {
            $record->remove($item);
        } catch (DomainConflict $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('goals.show', $model->id)->with('status', __('goals.contribution.deleted'));
    }

    public function saveAutosave(SaveGoalAutosaveForm $request, int $goal, GoalAutosavePlans $plans): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);

        try {
            $plans->save($model, $request->validated());
        } catch (DomainConflict $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        } catch (ValidationException $e) {
            // Servisin kendi kuralları (hesap para birimi, ulaşılmış hedef) da formun çantasına.
            throw $e->errorBag('autosave');
        }

        $key = $request->boolean('paused')
            ? 'goals.autosave.pausedToast'
            : ($request->has('resume') ? 'goals.autosave.resumed' : 'goals.autosave.saved');

        return redirect()->route('goals.show', $model->id)->with('status', __($key));
    }

    public function removeAutosave(int $goal, GoalAutosavePlans $plans): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);
        $plans->remove($model);

        return redirect()->route('goals.show', $model->id)->with('status', __('goals.autosave.removed'));
    }

    public function reverseRun(int $goal, int $run, ReverseGoalAutosave $reverse): RedirectResponse
    {
        $model = $this->find($goal);
        Gate::authorize('update', $model);
        if (! $model->autosaveRuns()->whereKey($run)->exists()) {
            abort(404);
        }

        try {
            $reverse->handle($model, $run);
        } catch (DomainConflict $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('goals.show', $model->id)->with('status', __('goals.contribution.reversed'));
    }

    /** @return array{state: string, months: int|null, finish: CarbonImmutable|null, slack: int|null} */
    private function forecast(Goal $goal, CarbonImmutable $today): array
    {
        return GoalForecast::of($goal->remaining()->minor, $goal->recentMonthly()->minor, $today, $goal->end_date->toImmutable());
    }

    private function find(int $id): Goal
    {
        return $this->goals->getGoal($id) ?? abort(404);
    }
}

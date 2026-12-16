<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveScenarioChangeForm;
use App\Http\Requests\Web\StoreScenarioForm;
use App\Models\Account;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\Scenarios\ChangeKind;
use App\Services\Planning\Scenarios\Scenarios;
use App\Services\Planning\Scenarios\ScenarioSimulator;
use App\Support\BusinessDate;
use App\View\ScenarioChart;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Senaryolar (ADR 0035): "ya olursa" denemeleri. Liste, senaryoları mevcut
 * planla yan yana koyar; senaryo sayfasında değişiklikler düzenlenir.
 * Gerçek kayıtlara hiçbir işlem yazılmaz.
 */
class ScenarioController extends Controller
{
    /** Dönem seçenekleri (ay). */
    public const RANGES = [6, 12, 24];

    private const DEFAULT_RANGE = 12;

    public function __construct(
        private Scenarios $scenarios,
        private CashflowForecast $forecast,
    ) {}

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $forecasts = $this->forecasts($userId, self::DEFAULT_RANGE, $today);
        $scenarios = Scenario::with('adjustments')->where('user_id', $userId)->orderByDesc('id')->get();

        $groups = [];
        foreach ($scenarios as $scenario) {
            $f = $forecasts[$scenario->currency] ?? null;
            $groups[$scenario->currency]['plan'] ??= $f === null ? null : [...ScenarioSimulator::outlook($f['points']), 'end_minor' => $f['end_minor']['expected']];
            $groups[$scenario->currency]['rows'][] = [
                'scenario' => $scenario,
                'result' => $f === null ? null : ScenarioSimulator::run($f, $scenario->adjustments, $today),
            ];
        }

        return view('scenarios.index', [
            'groups' => $groups,
            'currencies' => Account::where('user_id', $userId)->active()->distinct()->orderBy('currency')->pluck('currency'),
            'months' => self::DEFAULT_RANGE,
        ]);
    }

    public function store(StoreScenarioForm $request): RedirectResponse
    {
        $data = $request->validated();
        $template = (string) $data['template'];
        $scenario = $this->scenarios->create(
            (int) $request->user()->id,
            $data['name'] ?? __('scenarios.template.'.$template.'.name'),
            (string) $data['currency'],
            $template,
        );

        // Tutarı kullanıcıdan gelecek şablonlarda form doğru türle açılır.
        $kind = match ($template) {
            'purchase' => ChangeKind::OnceOut->value,
            'loan' => ChangeKind::MonthlyOut->value,
            default => null,
        };

        return redirect()->route('scenarios.show', array_filter(['scenario' => $scenario->id, 'tur' => $kind]))
            ->with('status', __('scenarios.toast.created'));
    }

    public function show(Request $request, int $scenario): View
    {
        $model = $this->find($scenario);
        Gate::authorize('view', $model);
        $today = BusinessDate::today();
        $months = in_array((int) $request->query('ay'), self::RANGES, true) ? (int) $request->query('ay') : self::DEFAULT_RANGE;

        $changes = $model->adjustments()->with('rule.category:id,name')->get();
        $f = $this->forecasts((int) $model->user_id, $months, $today)[$model->currency] ?? null;
        $editing = $request->filled('duzenle') ? $changes->firstWhere('id', $request->integer('duzenle')) : null;
        $asked = $request->query('tur');
        $rules = $this->scenarios->usableRules((int) $model->user_id, $model->currency)
            ->with('category:id,name')->orderByRaw("type = 'income' DESC")->orderByDesc('amount_minor')->get();

        // Açık hesap kalmadıysa tahmin yoktur; senaryo yine de düzenlenip silinebilir.
        $plan = $result = $chart = null;
        if ($f !== null) {
            $plan = [...ScenarioSimulator::outlook($f['points']), 'end_minor' => $f['end_minor']['expected']];
            $result = ScenarioSimulator::run($f, $changes, $today);
            $chart = ScenarioChart::build($f['points'], $result['points'], $today, $months);
        }

        return view('scenarios.show', [
            'scenario' => $model,
            'changes' => $changes,
            'months' => $months,
            'plan' => $plan,
            'result' => $result,
            'chart' => $chart,
            // Düzeltilen değişikliğin kuralı artık kullanılamıyorsa da seçenek olarak kalır.
            'rules' => $editing?->rule !== null && ! $rules->contains('id', $editing->recurring_rule_id) ? $rules->push($editing->rule) : $rules,
            'editing' => $editing,
            'kind' => $editing->kind ?? (is_string($asked) ? ChangeKind::tryFrom($asked) : null) ?? ChangeKind::OnceOut,
            'today' => $today,
        ]);
    }

    public function update(Request $request, int $scenario): RedirectResponse
    {
        $model = $this->find($scenario);
        Gate::authorize('update', $model);
        $model->update($request->validateWithBag('rename', ['name' => ['required', 'string', 'max:80']]));

        return redirect()->route('scenarios.show', $model->id)->with('status', __('scenarios.toast.renamed'));
    }

    public function copy(int $scenario): RedirectResponse
    {
        $model = $this->find($scenario);
        Gate::authorize('view', $model);

        return redirect()->route('scenarios.show', $this->scenarios->copy($model)->id)->with('status', __('scenarios.toast.copied'));
    }

    public function destroy(int $scenario): RedirectResponse
    {
        $model = $this->find($scenario);
        Gate::authorize('delete', $model);
        $model->delete();

        return redirect()->route('scenarios.index')->with('status', __('scenarios.toast.deleted'));
    }

    public function storeChange(SaveScenarioChangeForm $request, int $scenario): RedirectResponse
    {
        $model = $this->find($scenario);
        Gate::authorize('update', $model);
        $this->scenarios->addChange($model, $request->columns());

        return redirect()->route('scenarios.show', $model->id)->with('status', __('scenarios.toast.changeAdded'));
    }

    public function updateChange(SaveScenarioChangeForm $request, int $scenario, int $change): RedirectResponse
    {
        $this->findChange($scenario, $change)->update($request->columns());

        return redirect()->route('scenarios.show', $scenario)->with('status', __('scenarios.toast.changeUpdated'));
    }

    public function destroyChange(int $scenario, int $change): RedirectResponse
    {
        $this->findChange($scenario, $change)->delete();

        return redirect()->route('scenarios.show', $scenario)->with('status', __('scenarios.toast.changeDeleted'));
    }

    /** @return array<string, array<string, mixed>> Para birimi → tahmin. */
    private function forecasts(int $userId, int $months, CarbonImmutable $today): array
    {
        $days = (int) $today->diffInDays($today->addMonthsNoOverflow($months));

        return array_column($this->forecast->forecast($userId, $days, $today, onlyRules: true), null, 'currency');
    }

    /** Başkasının senaryosu da "yok" görünür. */
    private function find(int $id): Scenario
    {
        return Scenario::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }

    private function findChange(int $scenario, int $change): ScenarioChange
    {
        $model = $this->find($scenario);
        Gate::authorize('update', $model);

        return $model->adjustments()->whereKey($change)->first() ?? abort(404);
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Exceptions\DomainConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayOccurrenceForm;
use App\Http\Requests\Web\StoreRecurringForm;
use App\Http\Requests\Web\UpdateRecurringForm;
use App\Models\Account;
use App\Models\Project;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Services\CategoryService;
use App\Services\Insights\RecurringOutlook;
use App\Services\Planning\RecurringSuggestions;
use App\Support\BusinessDate;
use Closure;
use Collator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Düzenli işlemler: kurallar, ileriye bakış (bu ay kalan, gelecek ay),
 * kayıtlardan bulunan öneriler ve yanda ekleme/düzeltme formu. Takvim
 * (sıklık, aralık, ilk tarih) oluşturulduktan sonra değişmez.
 */
class RecurringController extends Controller
{
    public function __construct(
        private SaveRecurringRule $save,
        private RecurringSuggestions $suggestions,
        private CategoryService $categories,
    ) {}

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();

        $rules = RecurringRule::with('account:id,name,currency', 'category:id,name', 'project')
            ->where('user_id', $userId)
            ->orderByRaw('paused_at IS NOT NULL')
            ->orderByRaw('next_run_on IS NULL')
            ->orderBy('next_run_on')
            ->orderBy('id')
            ->get();

        $editing = $request->filled('duzenle') ? $rules->firstWhere('id', $request->integer('duzenle')) : null;
        $suggestions = $this->suggestions->open($userId);

        // "Düzenleyerek ekle": form öneriyle dolar, kullanıcı kontrol edip kaydeder.
        $prefill = null;
        $key = $request->query('oneri');
        if ($editing === null && is_string($key) && preg_match('/^[0-9a-f]{16}$/', $key) === 1) {
            foreach ($suggestions as $s) {
                if (hash_equals($s['key'], $key)) {
                    $prefill = $s;
                    break;
                }
            }
        }

        $collator = new Collator(app()->getLocale());

        return view('recurring.index', [
            'rules' => $rules,
            'waiting' => RecurringPending::open($userId)->get(),
            'outlook' => RecurringOutlook::of($rules, $today),
            'suggestions' => $suggestions,
            'editing' => $editing,
            'prefill' => $prefill,
            // Formda yalnızca ad ve para birimi gerekir; bakiye hesaplanmaz.
            'accounts' => Account::where('user_id', $userId)->active()->orderBy('id')->get(['id', 'name', 'currency']),
            'categories' => $this->categories->getUserCategories()
                ->sort(fn ($a, $b) => ((bool) $a->is_default <=> (bool) $b->is_default) ?: $collator->compare($a->name, $b->name))
                ->values(),
            'projects' => Project::listOf($userId),
            'today' => $today,
        ]);
    }

    public function store(StoreRecurringForm $request): RedirectResponse
    {
        $rule = $this->save->create((int) $request->user()->id, $request->validated());
        $backfill = $rule->transactions()->whereDate('date', '<', BusinessDate::todayString())->count();

        return redirect()->route('recurring.index')->with('status', $backfill > 0
            ? __('recurring.toast.createdWithBackfill', ['count' => $backfill])
            : __('recurring.toast.created'));
    }

    public function update(UpdateRecurringForm $request, int $recurring_rule): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        Gate::authorize('update', $rule);
        $this->save->update($rule, $request->validated());

        return redirect()->route('recurring.index')->with('status', __('recurring.toast.updated'));
    }

    /** Bekleyen faturayı gerçek tutarla kaydeder. */
    public function pay(PayOccurrenceForm $request, int $recurring_rule, string $date, SettleOccurrence $settle): RedirectResponse
    {
        return $this->settle($recurring_rule, $date, fn (RecurringRule $rule) => $settle->pay($rule->user_id, $rule->id, $date,
            (string) $request->validated('amount'), $request->validated('date') ?? $date), 'recurring.pending.paid');
    }

    /** Bu dönem ödeme yok ya da başka yerde kayıtlı: bekleyen kapanır. */
    public function skip(int $recurring_rule, string $date, SettleOccurrence $settle): RedirectResponse
    {
        return $this->settle($recurring_rule, $date, fn (RecurringRule $rule) => $settle->skip($rule->user_id, $rule->id, $date), 'recurring.pending.skipped');
    }

    /** @param  Closure(RecurringRule): mixed  $do */
    private function settle(int $id, string $date, Closure $do, string $done): RedirectResponse
    {
        $rule = $this->find($id);
        Gate::authorize('update', $rule);
        abort_if(BusinessDate::parseStrict($date) === null, 404);
        try {
            $do($rule);
        } catch (DomainConflict $e) {
            return redirect()->route('recurring.index')->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('recurring.index')->with('status', __($done, ['name' => $rule->description ?: ($rule->category->name ?? '')]));
    }

    /** Durdurur ya da sürdürür; sürdürülünce durdurulduğu süredeki tekrarlar yazılmaz. */
    public function pause(Request $request, int $recurring_rule): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        Gate::authorize('update', $rule);
        $paused = $request->validate(['paused' => ['required', 'boolean']])['paused'];
        $paused = filter_var($paused, FILTER_VALIDATE_BOOLEAN);
        $this->save->update($rule, ['paused' => $paused]);

        return back()->with('status', __($paused ? 'recurring.toast.paused' : 'recurring.toast.resumed'));
    }

    public function destroy(int $recurring_rule): RedirectResponse
    {
        $rule = $this->find($recurring_rule);
        Gate::authorize('delete', $rule);
        $this->save->delete($rule);

        return redirect()->route('recurring.index')->with('status', __('recurring.toast.deleted'));
    }

    public function accept(Request $request, string $key): RedirectResponse
    {
        $rule = $this->suggestions->accept((int) $request->user()->id, $key);
        if ($rule === null) {
            return back()->withErrors(['form' => __('web.recurring.suggestionGone')]);
        }

        return redirect()->route('recurring.index')->with('status', __('recurring.suggestions.accepted', [
            'name' => $rule->description ?: ($rule->category->name ?? ''),
            'date' => $rule->start_date->locale(app()->getLocale())->translatedFormat('j F'),
        ]));
    }

    public function dismiss(Request $request, string $key): RedirectResponse
    {
        if (! $this->suggestions->dismiss((int) $request->user()->id, $key)) {
            return back()->withErrors(['form' => __('web.recurring.suggestionGone')]);
        }

        return redirect()->route('recurring.index')->with('status', __('recurring.suggestions.dismissed'));
    }

    /** Başkasının kuralı da "yok" görünür. */
    private function find(int $id): RecurringRule
    {
        return RecurringRule::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}

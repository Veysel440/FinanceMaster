<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveNetWorthValueForm;
use App\Http\Requests\Web\StoreNetWorthItemForm;
use App\Models\NetWorthItem;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\NetWorthItems;
use App\Support\BusinessDate;
use App\View\NetWorthChart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Net varlık (ADR 0036): varlıklar, borçlar, aylık geçmiş ve değişimin
 * nedenleri. Hesaplar kendiliğinden gelir; ev, araç, kredi gibi kalemler
 * burada elle izlenir.
 */
class NetWorthController extends Controller
{
    /** Geçmiş seçenekleri (ay); en uzunu config market.history_months kadardır. */
    public const RANGES = [6, 12, 24];

    private const DEFAULT_RANGE = 12;

    public function __construct(private NetWorthItems $items) {}

    public function index(Request $request, NetWorth $netWorth): View
    {
        $user = $request->user();
        $months = in_array((int) $request->query('ay'), self::RANGES, true) ? (int) $request->query('ay') : self::DEFAULT_RANGE;
        $today = BusinessDate::today();
        $h = $netWorth->for((int) $user->id, (string) $user->currency, $months, $today);

        return view('net-worth.index', [
            'h' => $h,
            'stale' => $netWorth->isStale((string) $user->currency, $h['positions']),
            'chart' => NetWorthChart::build($h['points']),
            'groups' => NetWorthChart::groups($h['positions'], $h['converter'], (string) $user->currency),
            'closed' => NetWorthItem::where('user_id', $user->id)->whereNotNull('closed_on')->orderByDesc('closed_on')->get(),
            'currency' => (string) $user->currency,
            'months' => $months,
            'today' => $today,
        ]);
    }

    public function store(StoreNetWorthItemForm $request): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'kind', 'currency']);
        $this->items->create((int) $request->user()->id, $data, (string) $request->validated('valued_on'), $request->minor());

        return redirect()->route('net-worth.index')->with('status', __('networth.toast.created'));
    }

    public function show(int $item): View
    {
        $model = $this->find($item);
        Gate::authorize('view', $model);

        return view('net-worth.show', ['item' => $model->load('values'), 'today' => BusinessDate::today()]);
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('update', $model);
        $data = $request->validateWithBag('item', [
            'name' => ['required', 'string', 'max:80'],
            'closed_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.SaveNetWorthValueForm::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
        ], [], ['name' => __('networth.form.name'), 'closed_on' => __('networth.item.closedOn')]);
        $this->items->update($model, ['name' => $data['name'], 'closed_on' => $data['closed_on'] ?? null]);

        return redirect()->route('net-worth.show', $model->id)->with('status', __('networth.toast.updated'));
    }

    public function destroy(Request $request, int $item): RedirectResponse|View
    {
        $model = $this->find($item);
        Gate::authorize('delete', $model);
        // Geri alınamaz: tarayıcı onayı (JavaScript) çalışmadıysa onay sayfası gösterilir.
        if (! $request->boolean('_confirmed')) {
            return view('confirm-deletion');
        }
        $this->items->delete($model);

        return redirect()->route('net-worth.index')->with('status', __('networth.toast.deleted'));
    }

    public function storeValue(SaveNetWorthValueForm $request, int $item): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('update', $model);
        $this->items->setValue($model, (string) $request->validated('valued_on'), $request->minor());

        return redirect()->route('net-worth.show', $model->id)->with('status', __('networth.toast.valueSaved'));
    }

    public function destroyValue(int $item, int $value): RedirectResponse
    {
        $model = $this->find($item);
        Gate::authorize('update', $model);
        abort_unless($this->items->deleteValue($model, $value), 404);

        return redirect()->route('net-worth.show', $model->id)->with('status', __('networth.toast.valueDeleted'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): NetWorthItem
    {
        return NetWorthItem::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}

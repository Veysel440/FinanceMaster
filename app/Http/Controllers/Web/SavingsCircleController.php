<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\MarkCircleRoundForm;
use App\Http\Requests\Web\SaveSavingsCircleForm;
use App\Models\Account;
use App\Models\SavingsCircle;
use App\Models\SavingsCircleRound;
use App\Services\Circles\SavingsCircles;
use App\Services\Debts\DebtCash;
use App\Services\Market\MarketRates;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Gün takibi: sıra, verilen ve alınan, kalan alacak ya da borç (ADR 0093); hesaba ve portföye yansıtma (ADR 0094). */
class SavingsCircleController extends Controller
{
    public function __construct(private SavingsCircles $circles) {}

    public function index(Request $request, MarketRates $rates): View
    {
        $today = BusinessDate::today()->startOfDay();
        $all = SavingsCircle::with('rounds.transfer')->where('user_id', $request->user()->id)->orderBy('name')->orderBy('id')->get();
        [$finished, $open] = $all->partition(fn (SavingsCircle $c) => $c->isFinished());

        $marking = $request->filled('isaretle') ? $all->flatMap->rounds->whereNull('done_on')->firstWhere('id', $request->integer('isaretle')) : null;
        $owner = $marking === null ? null : $all->firstWhere('id', $marking->savings_circle_id);

        return view('circles.index', [
            // Günü en yakın (ya da geçmiş) olan üstte.
            'open' => $open->sortBy(fn (SavingsCircle $c) => $c->rounds->whereNull('done_on')->min('due_on')?->toDateString())->values(),
            'finished' => $finished->values(),
            'editing' => $request->filled('duzenle') ? $all->firstWhere('id', $request->integer('duzenle')) : null,
            'editingRound' => $request->filled('donem') ? $all->flatMap->rounds->firstWhere('id', $request->integer('donem')) : null,
            'marking' => $marking,
            'accounts' => $owner === null ? [] : $this->accounts($owner, $marking),
            // Gün boyunca aynı yer kullanılır: son seçilen hazır gelir.
            'lastTarget' => $owner === null ? '' : $this->target($owner->rounds->whereNotNull('done_on')->sortBy('updated_at')->last()),
            'rates' => array_column($rates->latest(), null, 'symbol'),
            'today' => $today,
        ]);
    }

    public function store(SaveSavingsCircleForm $request): RedirectResponse
    {
        $this->circles->save((int) $request->user()->id, $request->circle(), $request->integer('rounds'), $request->turns());

        return redirect()->route('circles.index')->with('status', __('circle.toast.added'));
    }

    public function update(SaveSavingsCircleForm $request, int $circle): RedirectResponse
    {
        $model = $this->find($circle);
        $this->circles->save($model->user_id, $request->circle(), $request->integer('rounds'), $request->turns(), $model);

        return redirect()->route('circles.index')->with('status', __('circle.toast.updated'));
    }

    /** Dönemin gününü ve alacak kişiyi değiştirir. */
    public function round(Request $request, int $circle, int $number): RedirectResponse
    {
        $round = $this->find($circle)->rounds->firstWhere('number', $number) ?? abort(404);
        $round->update($request->validate([
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
            'person' => ['nullable', 'string', 'max:60'],
        ], [], ['due_on' => __('circle.round.due_on'), 'person' => __('circle.round.person')]));

        return redirect()->to(route('circles.index').'#gun-'.$circle)->with(['status' => __('circle.toast.roundUpdated'), 'circle' => $circle]);
    }

    /** Dönemi verildi/alındı işaretler ya da geri alır; seçildiyse hesaba ya da portföye de yazar. */
    public function mark(MarkCircleRoundForm $request, int $circle, int $number): RedirectResponse
    {
        $done = $request->boolean('done');
        $model = $this->find($circle);
        if ($done) {
            $this->circles->mark($model, $number, BusinessDate::today()->startOfDay(), $request->validated('done_on'), $request->accountId(), $request->paidMinor(), $request->toPortfolio());
        } else {
            $this->circles->unmark($model, $number);
        }

        return redirect()->to(route('circles.index').'#gun-'.$circle)->with(['status' => __($done ? 'circle.toast.marked' : 'circle.toast.unmarked'), 'circle' => $circle]);
    }

    public function markMissed(int $circle): RedirectResponse
    {
        $this->circles->markMissed($this->find($circle), BusinessDate::today()->startOfDay());

        return redirect()->to(route('circles.index').'#gun-'.$circle)->with('status', __('circle.toast.marked'));
    }

    public function destroy(int $circle): RedirectResponse
    {
        $model = $this->find($circle, 'delete');
        $this->circles->delete($model);

        return redirect()->route('circles.index')->with('status', __('circle.toast.deleted'));
    }

    /** @return list<Account> Paranın çıkabileceği ya da girebileceği hesaplar; altın alınırken yoktur. */
    private function accounts(SavingsCircle $circle, SavingsCircleRound $round): array
    {
        $currency = $circle->currency() ?? ($round->mine ? null : 'TRY');

        return $currency === null ? [] : Account::where('user_id', $circle->user_id)->orderBy('name')->get()->filter(fn (Account $a) => DebtCash::accepts($a, $currency))->values()->all();
    }

    private function target(?SavingsCircleRound $round): string
    {
        return match (true) {
            $round?->portfolio_trade_id !== null => MarkCircleRoundForm::PORTFOLIO,
            $round?->transfer_id !== null => (string) ($round->transfer->from_account_id ?? $round->transfer->to_account_id),
            default => '',
        };
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id, string $ability = 'update'): SavingsCircle
    {
        $circle = SavingsCircle::with('rounds')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
        Gate::authorize($ability, $circle);

        return $circle;
    }
}

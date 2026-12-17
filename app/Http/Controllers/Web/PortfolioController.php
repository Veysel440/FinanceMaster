<?php

namespace App\Http\Controllers\Web;

use App\Domain\Market\MarketSymbol;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SavePortfolioTradeForm;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Services\Market\MarketRates;
use App\Services\Portfolio\Portfolio;
use App\Services\Portfolio\PortfolioTrades;
use App\Support\BusinessDate;
use App\View\PortfolioView;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Altın ve döviz portföyü (ADR 0040): eldekiler, kâr ve alış/satış kayıtları. */
class PortfolioController extends Controller
{
    private const PER_PAGE = 25;

    /** Grafikteki ay sonu sayısı. */
    private const MONTHS = 12;

    public function __construct(private PortfolioTrades $trades, private MarketRates $rates) {}

    public function index(Request $request, Portfolio $portfolio): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $dates = [];
        for ($i = self::MONTHS - 1; $i >= 0; $i--) {
            $dates[] = $today->startOfMonth()->subMonthsNoOverflow($i)->subDay();
        }
        $dates[] = $today;

        $asked = $request->query('varlik');
        $filter = is_string($asked) ? MarketSymbol::tryFrom($asked) : null;
        $result = $portfolio->for($userId, $dates);

        return view('portfolio.index', [
            'p' => PortfolioView::build($result['assets'], array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates)),
            'gains' => $result['gains'],
            'filter' => $filter,
            'symbols' => array_values(array_filter(MarketSymbol::cases(), fn (MarketSymbol $s) => in_array($s->value, array_column($result['assets'], 'symbol'), true))),
            'records' => PortfolioTrade::where('user_id', $userId)
                ->when($filter !== null, fn ($q) => $q->where('symbol', $filter->value))
                ->orderByDesc('traded_on')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            ...$this->form($userId),
        ]);
    }

    public function store(SavePortfolioTradeForm $request): RedirectResponse
    {
        $trade = $this->trades->create((int) $request->user()->id, $request->trade(), $request->accountId());

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.'.$trade->side));
    }

    public function edit(int $trade): View
    {
        $model = $this->find($trade);
        Gate::authorize('update', $model);

        return view('portfolio.edit', ['trade' => $model, ...$this->form((int) $model->user_id, $model->accountId())]);
    }

    public function update(SavePortfolioTradeForm $request, int $trade): RedirectResponse
    {
        $model = $this->find($trade);
        Gate::authorize('update', $model);
        $this->trades->update($model, $request->trade(), $request->accountId());

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.updated'));
    }

    public function destroy(int $trade): RedirectResponse
    {
        $model = $this->find($trade);
        Gate::authorize('delete', $model);
        $this->trades->delete($model);

        return redirect()->route('portfolio.index')->with('status', __('portfolio.toast.deleted'));
    }

    /** @return array{accounts: Collection<int, Account>, foreign: list<string>, rates: array<string, array{buy: int, sell: int}>, today: CarbonImmutable} */
    private function form(int $userId, ?int $linked = null): array
    {
        $accounts = Account::where('user_id', $userId)->orderBy('id')->get()->toBase();
        $rates = [];
        foreach ($this->rates->latest() as $rate) {
            // Kullanıcı alırken satış, satarken alış fiyatıyla işlem yapar.
            $rates[$rate->symbol] = ['buy' => $rate->sell, 'sell' => $rate->buy];
        }

        return [
            'accounts' => $accounts->filter(fn (Account $a) => PortfolioTrades::accepts($a) && (! $a->isArchived() || $a->id === $linked))->values(),
            'foreign' => array_values(array_unique(array_diff(
                $accounts->reject(fn (Account $a) => $a->isArchived())->pluck('currency')->all(), ['TRY'],
            ))),
            'rates' => $rates,
            'today' => BusinessDate::today(),
        ];
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): PortfolioTrade
    {
        return PortfolioTrade::with('transfer')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}

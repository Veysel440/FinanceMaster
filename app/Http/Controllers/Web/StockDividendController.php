<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveDividendForm;
use App\Models\Stock;
use App\Models\Transaction;
use App\Services\Stocks\StockDividends;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Temettü (ADR 0081): gelir yazar ya da kayıtlı geliri hisseye bağlar. Tutar ve gün işlem sayfasından düzeltilir. */
class StockDividendController extends Controller
{
    public function __construct(private StockDividends $dividends) {}

    public function store(SaveDividendForm $request, int $stock): RedirectResponse
    {
        $model = Stock::findOrFail($stock);
        $userId = (int) $request->user()->id;
        $data = $request->validated();
        if (isset($data['income_transaction_id'])) {
            $this->dividends->link(Transaction::where('user_id', $userId)->findOrFail((int) $data['income_transaction_id']), $model->id);
        } else {
            $this->dividends->create($userId, $model, [
                'account_id' => (int) $data['account_id'], 'amount' => (string) $data['amount'], 'date' => (string) $data['date'], 'description' => $data['note'] ?? null,
            ]);
        }

        return redirect()->route('stocks.show', $model->id)->with('status', __('stocks.toast.dividend'));
    }

    /** Yalnızca bağı kaldırır; gelir kaydı durur. */
    public function destroy(int $transaction): RedirectResponse
    {
        abort_unless(config('stocks.enabled'), 404);
        $income = Transaction::where('user_id', auth()->id())->whereNotNull('stock_id')->findOrFail($transaction);
        Gate::authorize('update', $income);
        $stockId = $income->stock_id;
        $this->dividends->link($income, null);

        return redirect()->route('stocks.show', $stockId)->with('status', __('stocks.toast.dividendUnlinked'));
    }
}

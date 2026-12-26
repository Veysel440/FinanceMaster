<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveStockEventForm;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Services\Portfolio\Asset;
use App\Services\Stocks\StockTrades;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Bölünme: bedelsiz, bedelli ve birleştirme (ADR 0078). Önce sonucu gösterir, onaylanınca kaydeder. */
class StockEventController extends Controller
{
    public function __construct(private StockTrades $trades) {}

    public function store(SaveStockEventForm $request, int $stock): RedirectResponse
    {
        return $this->save($request, Stock::findOrFail($stock), null, __('stocks.toast.split'));
    }

    public function edit(int $stockEvent): View
    {
        $model = $this->find($stockEvent);
        Gate::authorize('update', $model);

        return view('stocks.split', ['event' => $model, 'stock' => $model->stock, 'today' => BusinessDate::today()]);
    }

    public function update(SaveStockEventForm $request, int $stockEvent): RedirectResponse
    {
        $model = $this->find($stockEvent);
        Gate::authorize('update', $model);

        return $this->save($request, $model->stock()->firstOrFail(), $model, __('portfolio.toast.updated'));
    }

    public function destroy(int $stockEvent): RedirectResponse
    {
        $model = $this->find($stockEvent);
        Gate::authorize('delete', $model);
        $this->trades->deleteEvent($model);

        return redirect()->route('stocks.show', $model->stock_id)->with('status', __('portfolio.toast.deleted'));
    }

    private function save(SaveStockEventForm $request, Stock $stock, ?StockEvent $event, string $done): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        if ($request->isConfirmed()) {
            $this->trades->saveEvent($userId, $stock, $event, $request->event(), $request->oldPrices() ?? []);

            return redirect()->route('stocks.show', $stock->id)->with('status', $done);
        }

        $preview = $this->trades->previewEvent($userId, $stock, $event, $request->event(), $request->oldPrices());
        $row = fn (Asset $a): array => [
            'quantity' => $a->quantity(), 'price' => $a->price['price'], 'rights' => ($a->rights['open'] ?? false) ? $a->rights['left'] : 0, 'value' => $a->value(),
        ];

        // Dar ekranda form aşağıdadır; sonuç görünsün diye ona inilir.
        return redirect()->to(url()->previous(route('stocks.show', $stock->id)).($event === null ? '#ekle' : ''))->withInput()->with('preview', [
            'before' => $row($preview['before']), 'after' => $row($preview['after']), 'old' => $preview['old'],
            'confirm' => SaveStockEventForm::token($request->event(), array_column(array_filter($preview['old'], fn (array $o) => $o['checked']), 'day')),
        ]);
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): StockEvent
    {
        abort_unless(config('stocks.enabled'), 404);

        return StockEvent::with('stock')->whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}

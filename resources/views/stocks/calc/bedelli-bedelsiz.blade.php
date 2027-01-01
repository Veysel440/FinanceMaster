@use('App\Domain\Stocks\StockMath')
@use('App\View\AssetText')
@php
    $s = StockMath::split(...array_map('intval', array_values($input)));
    $lots = fn (int $v) => $masked ? '•••' : AssetText::decimal($v, $locale);
    $parts = array_filter([
        $s['bonus_lots'] > 0 ? __('stocks.calc.bedelli-bedelsiz.bonusLots', ['lots' => $lots($s['bonus_lots'])]) : null,
        $s['rights_lots'] > 0 ? __('stocks.calc.bedelli-bedelsiz.rightsLots', ['lots' => $lots($s['rights_lots'])]) : null,
    ]);
@endphp
@include('stocks.calc.rows', ['rows' => [
    // Fiyat on binde birdir; burada kuruşa yuvarlanır.
    [__('stocks.calc.bedelli-bedelsiz.price'), $money(intdiv($s['price'] + 50, 100)), null, 'text-ink'],
    [__('stocks.calc.bedelli-bedelsiz.lots'), $lots($s['lots']), implode(', ', $parts), 'text-ink'],
    ...($s['cost'] > 0 ? [[__('stocks.calc.bedelli-bedelsiz.cost'), $money($s['cost']), null, 'text-ink']] : []),
    [__('stocks.calc.bedelli-bedelsiz.before'), $money($s['before']), null, 'text-ink'],
    [__('stocks.calc.bedelli-bedelsiz.after'), $money($s['after']), null, 'text-ink'],
]])
@if ($s['skipped_loss'] > 0)
    <p class="figures mt-3 max-w-prose text-sm text-ink">{{ __('stocks.calc.bedelli-bedelsiz.skipped', ['loss' => $money($s['skipped_loss'])]) }}</p>
@endif

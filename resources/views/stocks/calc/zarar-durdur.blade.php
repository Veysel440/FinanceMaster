@use('App\Domain\Stocks\StockMath')
@use('App\View\AssetText')
@php($r = StockMath::risk(...array_values($input)))
@include('stocks.calc.rows', ['rows' => [
    [__('stocks.calc.zarar-durdur.cost'), $money($r['cost']), null, 'text-ink'],
    [__('stocks.calc.zarar-durdur.loss'), $money($r['loss']), $percent(-$r['loss_points']), 'text-danger'],
    ...($r['gain'] === null ? [] : [[__('stocks.calc.zarar-durdur.gain'), $money($r['gain']), $percent($r['gain_points']), 'text-income']]),
]])
@if ($r['reward'] !== null)
    <p class="figures mt-3 max-w-prose text-sm text-ink-2">{{ __('stocks.calc.zarar-durdur.reward', ['reward' => AssetText::decimal($r['reward'], $locale)]) }}</p>
@endif

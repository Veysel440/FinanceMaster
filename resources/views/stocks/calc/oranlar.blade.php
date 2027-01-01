@use('App\Domain\Stocks\StockMath')
@use('App\View\AssetText')
@php($r = StockMath::ratios(...array_values($input)))
@include('stocks.calc.rows', ['rows' => array_values(array_filter([
    $r['pe'] === null ? null : [__('stocks.calc.oranlar.pe'), AssetText::decimal($r['pe'], $locale), __('stocks.calc.oranlar.peText'), 'text-ink'],
    $r['pb'] === null ? null : [__('stocks.calc.oranlar.pb'), AssetText::decimal($r['pb'], $locale), __('stocks.calc.oranlar.pbText'), 'text-ink'],
    $r['yield_points'] === null ? null : [__('stocks.calc.oranlar.yield'), $percent($r['yield_points'], false), __('stocks.calc.oranlar.yieldText'), 'text-ink'],
]))])

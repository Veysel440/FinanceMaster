@use('App\Domain\Stocks\StockMath')
@use('App\View\AssetText')
@php($l = StockMath::leverage(...array_values($input)))
<p class="figures max-w-prose text-ink">{{ __('stocks.calc.kaldirac.result', ['total' => $money($l['total']), 'times' => AssetText::decimal($l['times'], $locale), 'drop' => $percent($l['wipeout_points'], false)]) }}</p>
@if ($l['call'] !== null)
    <p class="figures mt-3 max-w-prose text-ink">{{ $l['call']['drop_points'] === null ? __('stocks.calc.kaldirac.callNow') : __('stocks.calc.kaldirac.call', ['drop' => $percent($l['call']['drop_points'], false), 'value' => $money($l['call']['value'])]) }}</p>
@endif
<div class="mt-3 rounded-[4px] border border-rule bg-sheet px-4 py-2">
    <table class="figures w-full text-xs sm:text-sm">
        <caption class="sr-only">{{ __('stocks.calc.kaldirac.caption') }}</caption>
        <thead>
            <tr class="text-left text-xs text-ink-3">
                <th scope="col" class="py-1.5 font-medium">{{ __('stocks.calc.kaldirac.change') }}</th>
                <th scope="col" class="py-1.5 pl-2 text-right font-medium">{{ __('stocks.calc.kaldirac.left') }}</th>
                <th scope="col" class="py-1.5 pl-2 text-right font-medium">{{ __('stocks.calc.kaldirac.yours') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-rule">
            @foreach ($l['rows'] as $row)
                <tr>
                    <th scope="row" class="py-1.5 text-left font-normal text-ink-2">{{ $percent($row['change'] * 10) }}</th>
                    <td class="py-1.5 pl-2 text-right text-ink">{{ $money($row['left']) }}</td>
                    <td class="py-1.5 pl-2 text-right font-semibold {{ $row['points'] < 0 ? 'text-danger' : 'text-income' }}">{{ $percent($row['points']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if ($l['rows'][0]['left'] < 0)
    <p class="mt-3 max-w-prose text-sm text-danger">{{ __('stocks.calc.kaldirac.debt') }}</p>
@endif

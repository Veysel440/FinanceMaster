{{-- Eldekiler listesi: altın, döviz ve hisse ortak kullanır. $money, $date, $tone çağıran sayfadan gelir. --}}
@use('App\Domain\Market\MarketSymbol')
@use('App\Domain\Money\IntegerMath')
@use('App\Domain\Portfolio\Trade')
@use('App\Services\Stocks\StockPortfolio')
@use('App\View\AssetText')
@use('App\View\MarketRateText')
<ul class="divide-y divide-rule">
    @foreach ($held as ['asset' => $asset, 'share' => $share, 'gain' => $gain, 'points' => $points])
        @php
            // Bütün lotu satılmış hissede yalnızca hak kalmış olabilir: ortalaması yoktur.
            $average = $asset->quantity() === 0 ? null : IntegerMath::mulDiv($asset->cost(), Trade::UNIT * 100, $asset->quantity());
            $old = $asset->price['day'] < $today->toDateString();
            $quantity = $asset->stockId === null
                ? AssetText::quantity($asset->quantity(), MarketSymbol::from($asset->symbol), $locale, $masked)
                : AssetText::lots($asset->quantity(), $locale, $masked).(($asset->rights['open'] ?? false) ? ' '.__('stocks.rights.plus', ['lots' => AssetText::lots($asset->rights['left'], $locale, $masked)]) : '');
        @endphp
        <li class="px-4 py-3">
            <div class="flex items-baseline justify-between gap-3">
                <p class="min-w-0 font-medium text-ink">@if ($asset->stockId === null){{ AssetText::name($asset) }}@else<a href="{{ route('stocks.show', $asset->stockId) }}" class="underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ $asset->code }}</a>@endif <span class="figures font-normal text-ink-2">{{ $quantity }}</span></p>
                <p class="figures shrink-0 font-semibold text-ink">{{ $money($asset->value()) }}</p>
            </div>
            <div class="figures mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 text-xs text-ink-3">
                <p>
                    @unless ($masked || $average === null){{ __('portfolio.held.average', ['price' => MarketRateText::price($average, $locale)]) }} · @endunless
                    {{-- Kayıtlı piyasa fiyatı yoksa (hissede hiç yoktur) gösterilen, kullanıcının kendi yazdığıdır. --}}
                    {{ __('portfolio.held.now', ['price' => $masked && ! $asset->price['market'] ? $money(0) : MarketRateText::price($asset->price['price'], $locale)]) }}@if ($old) ({{ __('portfolio.held.priceOf', ['date' => $date($asset->price['day'], 'j M')]) }})@endif
                    @if ($asset->stockId !== null && StockPortfolio::isOld($asset->price['day'], $today)) <x-ui.tag tone="accent">{{ __('stocks.show.old') }}</x-ui.tag>@endif
                    @foreach (($levels[$asset->stockId] ?? null)?->alerts($asset->price['price']) ?? [] as $name) <x-ui.tag :tone="$name === 'target' ? 'good' : ($name === 'resistance' ? 'accent' : 'bad')">{{ __('stocks.levels.alerts.'.$name) }}</x-ui.tag>@endforeach
                </p>
                <p class="{{ $tone($gain) }}">{{ $money(abs($gain)) }} {{ __('portfolio.held.'.($gain < 0 ? 'loss' : 'gain')) }}@if ($points !== null), {{ AssetText::percent($points, $locale) }}@endif</p>
            </div>
            <div class="mt-2 flex items-center gap-2">
                <x-ui.meter class="flex-1" :percent="$share / 10" />
                <span class="figures w-12 shrink-0 text-right text-xs text-ink-2"><span aria-hidden="true">{{ AssetText::percent($share, $locale, signed: false) }}</span><span class="sr-only">{{ __('portfolio.held.share', ['share' => AssetText::percent($share, $locale, signed: false)]) }}</span></span>
            </div>
        </li>
    @endforeach
</ul>

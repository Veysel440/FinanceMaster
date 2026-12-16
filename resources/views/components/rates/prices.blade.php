{{--
    Altın ve döviz fiyatları (ADR 0034). Fiyat yoksa şerit ve kapak
    hiç görünmez, tablo bilgi verir. Değişimin yönü renkle birlikte ok ve ekran
    okuyucu metniyle taşınır. Kaynak adı yalnızca TCMB'nin kuru gösterilirken yazılır
    (kullanım koşulu).
      table: Kurlar sayfası · strip: genel bakış · cover: giriş sayfasının kapağı
--}}
@props(['rates', 'variant' => 'table'])
@use('App\View\MarketRateText')
@php
    $locale = app()->getLocale();
    $cover = $variant === 'cover';
    $muted = $cover ? 'text-cloth-muted' : 'text-ink-3';
@endphp
@if ($rates === [])
    @if ($variant === 'table')
        <p class="text-sm text-ink-2">{{ __('rates.empty') }}</p>
    @endif
@else
    @if ($variant === 'table')
        <div class="grid items-start gap-6 lg:grid-cols-2">
            @foreach (MarketRateText::groups($rates) as $group => $items)
                <x-ui.sheet :title="__('rates.groups.'.$group)" :id="'kur-'.$group" class="min-w-0">
                    <table class="w-full text-left">
                        <caption class="sr-only">{{ __('rates.groups.'.$group) }}</caption>
                        <thead class="border-b border-rule text-xs text-ink-3">
                            <tr>
                                <th scope="col" class="py-2 pl-3 font-medium sm:pl-4"><span class="sr-only">{{ __('rates.columns.name') }}</span></th>
                                <th scope="col" class="px-1 py-2 text-right font-medium sm:px-2">{{ __('rates.columns.buy') }}</th>
                                <th scope="col" class="px-1 py-2 text-right font-medium sm:px-2">{{ __('rates.columns.sell') }}</th>
                                <th scope="col" class="py-2 pr-3 pl-1 text-right font-medium sm:pr-4">{{ __('rates.columns.change') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($items as $rate)
                                <tr>
                                    <th scope="row" class="py-2.5 pl-3 text-sm font-medium text-ink sm:pl-4">{{ __('rates.symbols.'.$rate->symbol) }} @if ($group === 'currencies')<span class="text-xs font-normal whitespace-nowrap text-ink-3">{{ strtoupper($rate->symbol) }}</span>@endif</th>
                                    <td class="figures px-1 py-2.5 text-right text-xs whitespace-nowrap text-ink-2 sm:px-2 sm:text-sm">{{ MarketRateText::price($rate->buy, $locale) }}</td>
                                    <td class="figures px-1 py-2.5 text-right text-xs font-semibold whitespace-nowrap text-ink sm:px-2 sm:text-sm">{{ MarketRateText::price($rate->sell, $locale) }}</td>
                                    <td class="py-2.5 pr-3 pl-1 text-right text-xs sm:pr-4"><x-rates.change :points="$rate->change" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.sheet>
            @endforeach
        </div>
    @else
        <dl @class(['grid grid-cols-3', 'divide-x divide-rule' => ! $cover, 'divide-x divide-cloth-ink/20' => $cover])>
            @foreach ($rates as $rate)
                <div @class(['min-w-0', 'px-3 py-3 sm:px-5' => ! $cover, 'px-3 first:pl-0 last:pr-0' => $cover])>
                    <dt class="text-xs {{ $muted }}">{{ __('rates.symbols.'.$rate->symbol) }}</dt>
                    <dd @class(['figures mt-0.5 font-semibold whitespace-nowrap', 'text-sm text-ink sm:text-xl' => ! $cover, 'text-sm text-cloth-ink sm:text-base' => $cover])>{{ MarketRateText::price($rate->sell, $locale) }}</dd>
                    <dd class="mt-0.5 text-xs"><x-rates.change :points="$rate->change" :cover="$cover" /></dd>
                </div>
            @endforeach
        </dl>
    @endif

    <p @class(['text-xs', $muted, 'border-t border-rule px-4 py-2' => $variant === 'strip', 'mt-3' => $variant !== 'strip'])>
        @if ($variant !== 'table')
            {{ __('rates.sellNote') }} ·
        @endif
        {{ __('rates.updated') }}:
        @foreach (MarketRateText::sources($rates) as $source => $at)
            @if ($source === 'tcmb')
                <a href="https://www.tcmb.gov.tr/" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">{{ __('rates.tcmb') }}</a>
            @endif
            <time datetime="{{ $at->toIso8601ZuluString() }}" class="figures">{{ MarketRateText::time($at, $locale) }}</time>@if (! $loop->last) · @endif
        @endforeach
        @if (MarketRateText::isStale($rates))
            <strong @class(['block font-semibold', 'text-danger' => ! $cover, 'text-cloth-ink' => $cover])>{{ __('rates.stale') }}</strong>
        @endif
    </p>
@endif

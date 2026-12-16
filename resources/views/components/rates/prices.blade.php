{{--
    Altın ve döviz fiyatları (ADR 0034). Fiyat yoksa şerit ve kapak
    hiç görünmez, tablo bilgi verir. Değişimin yönü renkle birlikte ok ve ekran
    okuyucu metniyle taşınır. Kaynak adı yalnızca TCMB'nin kuru gösterilirken yazılır
    (kullanım koşulu).
      table: Kurlar sayfası · strip: genel bakış · cover: giriş sayfasının kapağı
--}}
@props(['rates', 'variant' => 'table', 'pending' => false])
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
        {{-- Düzen ekrana değil kutunun genişliğine bakar: dar kutuda günlük değişim
             adın altına iner, en dar telefonda alış gizlenir; satırlar hep eşit yükseklikte. --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            @foreach (MarketRateText::groups($rates) as $group => $items)
                <x-ui.sheet :title="__('rates.groups.'.$group)" :id="'kur-'.$group" class="@container min-w-0">
                    <table class="w-full text-left">
                        <caption class="sr-only">{{ __('rates.groups.'.$group) }}</caption>
                        <thead class="border-b border-rule text-xs text-ink-3">
                            <tr>
                                <th scope="col" class="py-2 pl-4 font-medium"><span class="sr-only">{{ __('rates.columns.name') }}</span></th>
                                <th scope="col" class="hidden py-2 pl-2 text-right font-medium @xs:table-cell">{{ __('rates.columns.buy') }}</th>
                                <th scope="col" class="py-2 pr-4 pl-2 text-right font-medium @sm:pl-3 @md:pr-2">{{ __('rates.columns.sell') }}</th>
                                <th scope="col" class="hidden py-2 pr-4 pl-3 text-right font-medium @md:table-cell">{{ __('rates.columns.change') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($items as $rate)
                                <tr>
                                    <th scope="row" class="py-2.5 pl-4 text-sm font-medium whitespace-nowrap text-ink">
                                        {{ __('rates.symbols.'.$rate->symbol) }}
                                        @if ($group === 'currencies')
                                            <span class="hidden text-xs font-normal text-ink-3 @md:inline">{{ strtoupper($rate->symbol) }}</span>
                                        @endif
                                        <span class="mt-0.5 block text-xs font-normal @md:hidden"><x-rates.change :points="$rate->change" /></span>
                                    </th>
                                    <td class="figures hidden py-2.5 pl-2 text-right text-[0.8125rem] whitespace-nowrap text-ink-2 @xs:table-cell @sm:text-sm">{{ MarketRateText::price($rate->buy, $locale) }}</td>
                                    <td class="figures py-2.5 pr-4 pl-2 text-right text-[0.8125rem] font-semibold whitespace-nowrap text-ink @sm:pl-3 @sm:text-sm @md:pr-2">{{ MarketRateText::price($rate->sell, $locale) }}</td>
                                    <td class="hidden py-2.5 pr-4 pl-3 text-right text-xs @md:table-cell"><x-rates.change :points="$rate->change" /></td>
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
        @if ($pending)
            <span class="block">{{ __('rates.refreshing') }}</span>
        @elseif (MarketRateText::isStale($rates))
            <strong @class(['block font-semibold', 'text-danger' => ! $cover, 'text-cloth-ink' => $cover])>{{ __('rates.stale') }}</strong>
        @endif
    </p>
@endif

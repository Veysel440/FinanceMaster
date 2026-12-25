{{-- Eldeki bütün hisselerin fiyatı tek formda (ADR 0078); boş bırakılan değişmez. --}}
@use('App\Http\Requests\Web\SaveStockPricesForm')
@use('App\Services\Stocks\StockPortfolio')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $price = fn (int $p) => $masked ? MoneyFormatter::format(0, 'TRY', $locale, true) : MarketRateText::price($p, $locale);
    $typed = (array) old('prices', []);
@endphp
<x-layouts.app :title="__('stocks.prices.title')">
    <p class="mb-2 text-sm"><a href="{{ route('portfolio.index') }}#hisseler" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('portfolio.title') }}</a></p>
    <x-ui.page-header :title="__('stocks.prices.title')" :note="__('stocks.prices.note')" />

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-6">{{ $errors->first() }}</x-ui.alert>
    @endif

    @if ($held === [])
        <p class="text-sm text-ink-2">{{ __('stocks.prices.none') }}</p>
    @else
        <form method="POST" action="{{ route('stocks.prices.update') }}" class="max-w-2xl space-y-6">
            @csrf
            @method('PUT')
            <div class="max-w-56">
                <x-ui.field name="day" type="date" :label="__('stocks.prices.day')" :value="$today->toDateString()" required :min="SaveStockPricesForm::EARLIEST" :max="$today->toDateString()" />
            </div>
            <x-ui.sheet>
                <ul class="divide-y divide-rule">
                    @foreach ($held as $asset)
                        @php
                            $id = $asset->stockId;
                            $error = $errors->first("prices.{$id}");
                            $old = $typed[$id] ?? null;
                        @endphp
                        <li class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <div class="min-w-0 flex-1 basis-40">
                                    <label for="fiyat-{{ $id }}" class="font-semibold text-ink">{{ $asset->code }}</label>
                                    <p class="figures text-xs text-ink-3">
                                        {{ $price($asset->price['price']) }} · {{ \Carbon\CarbonImmutable::parse($asset->price['day'])->locale($locale)->translatedFormat('j M Y') }}
                                        @if (StockPortfolio::isOld($asset->price['day'], $today))
                                            <x-ui.tag tone="accent" class="ml-1">{{ __('stocks.show.old') }}</x-ui.tag>
                                        @endif
                                    </p>
                                </div>
                                <a href="{{ $stocks[$id]->priceUrl($locale) }}" target="_blank" rel="noopener noreferrer" class="py-1 text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.show.openPrice') }}<span class="sr-only"> {{ __('stocks.list.priceSr', ['code' => $asset->code]) }}</span></a>
                                <input id="fiyat-{{ $id }}" name="prices[{{ $id }}]" value="{{ is_string($old) ? $old : '' }}" inputmode="decimal" maxlength="20" autocomplete="off" @if ($error) aria-invalid="true" aria-describedby="fiyat-{{ $id }}-hata" @endif
                                    @class(['w-28 rounded-[3px] border bg-sheet px-3 py-2 text-right text-ink transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent', 'border-danger' => $error, 'border-rule-strong' => ! $error])>
                            </div>
                            @if ($error)
                                <p id="fiyat-{{ $id }}-hata" class="mt-2 text-sm text-danger">{{ $error }}</p>
                                <div class="mt-2">@include('stocks.partials.confirm', ['name' => "confirm[{$id}]", 'token' => session("confirm.prices.{$id}")])</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>
            <x-ui.button>{{ __('stocks.prices.submit') }}</x-ui.button>
        </form>
    @endif
</x-layouts.app>

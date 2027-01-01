{{-- "Başlamadan önce" (ADR 0097): kullanıcının TL kayıtlarından üç bilgi. Puan ve tavsiye yoktur. --}}
@use('App\Services\Stocks\StockStart')
@use('App\View\PercentText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, Privacy::enabled());
    ['fund' => $fund, 'cards' => $cards, 'cash' => $cash] = $start;
    $blocks = [
        'fund' => [
            match (true) {
                ! $fund['chosen'] => __('stocks.start.fund.unset'),
                $fund['covered'] === null => __('stocks.start.fund.missing'),
                // Ay sayısı, gider bilinince fonu ele verir; fon sayfasında da gizlenir (ADR 0060).
                default => __('stocks.start.fund.covered', [...(Privacy::enabled() ? ['months' => '•••', 'days' => '•••'] : $fund['covered']), 'target' => $fund['target_months']]),
            },
            [route('emergency-fund.index') => __('stocks.start.fund.link')],
        ],
        'cards' => [
            match (true) {
                $cards === null => __('stocks.start.cards.none'),
                $cards['late_minor'] === 0 => __('stocks.start.cards.clear', ['debt' => $money($cards['debt_minor'])]),
                default => __('stocks.start.cards.late', ['late' => $money($cards['late_minor']), 'rate' => PercentText::basisPoints($cards['rate'], $locale)]),
            },
            $cards === null ? [] : [route('cards.index') => __('stocks.start.cards.link'), ...($cards['late_minor'] > 0 ? [route('cards.payoff') => __('stocks.start.cards.plan')] : [])],
        ],
        'cash' => [
            $cash === null ? __('stocks.start.cash.none') : __('stocks.start.cash.text', ['now' => $money($cash['now_minor']), 'days' => StockStart::DAYS, 'payments' => $money($cash['payments_minor']), 'income' => $money($cash['income_minor'])]).' '.__('stocks.start.cash.limits'),
            $cash === null ? [] : [route('cashflow.index') => __('stocks.start.cash.link')],
        ],
    ];
@endphp
<x-layouts.app :title="__('stocks.start.title')">
    @include('stocks.partials.nav')
    <x-ui.page-header :title="__('stocks.start.title')" :note="__('stocks.start.note')" />

    <div class="max-w-prose space-y-6">
        @foreach ($blocks as $key => [$text, $links])
            <x-ui.sheet :title="__('stocks.start.'.$key.'.title')" :id="$key">
                <div class="space-y-2 p-4">
                    <p class="figures text-ink">{{ $text }}</p>
                    <p class="text-sm text-ink-2">{{ __('stocks.start.'.$key.'.why') }}</p>
                    @if ($links !== [])
                        <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            @foreach ($links as $href => $label)
                                <a href="{{ $href }}" class="text-accent underline underline-offset-2">{{ $label }}</a>
                            @endforeach
                        </p>
                    @endif
                </div>
            </x-ui.sheet>
        @endforeach

        <section aria-labelledby="bilgi-baslik">
            <h2 id="bilgi-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('stocks.start.know.title') }}</h2>
            <ul class="mt-3 list-disc space-y-2 pl-5 text-ink-2">
                @foreach (__('stocks.start.know.items') as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
            <p class="mt-3 text-sm"><a href="https://spk.gov.tr/yatirimcilar/izinsiz-sermaye-piyasasi-faaliyetleri" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('stocks.start.spk') }}</a></p>
        </section>
    </div>
</x-layouts.app>

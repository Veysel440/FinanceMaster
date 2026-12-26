{{--
    Portföy (ADR 0040, 0078): altın, döviz ve hissenin bugünkü değeri ve kâr, eldekiler, değer
    ve maliyet grafiği, alış/satış kayıtları ve kayıt formu. Gizlilik modunda
    tutar ve miktar gizlenir, grafik çizilmez; piyasa fiyatı görünür.
--}}
@use('App\Services\Portfolio\Asset')
@use('App\Services\Stocks\StockPortfolio')
@use('App\View\AssetText')
@use('App\View\ChartScale')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $date = fn ($d, string $fmt = 'j M Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $tone = fn (int $m) => $m < 0 ? 'text-danger' : ($m > 0 ? 'text-income' : 'text-ink-2');
    $hasGold = $records->total() > 0 || $filter !== null;
    $empty = ! $hasGold && $stocks === [];
    $gold = array_values(array_filter($p['held'], fn (array $h) => $h['asset']->stockId === null));
    $shares = array_values(array_filter($p['held'], fn (array $h) => $h['asset']->stockId !== null));
    $soldOut = array_filter($stocks, fn (Asset $a) => ! $a->isHeld());
    $oldPrices = array_map(fn (Asset $a) => $a->code, array_filter($stocks, fn (Asset $a) => $a->isHeld() && StockPortfolio::isOld($a->price['day'], $today)));
@endphp
<x-layouts.app :title="__('portfolio.title')">
    <x-ui.page-header :title="__('portfolio.title')" :note="__($stocks === [] ? 'portfolio.note' : 'stocks.portfolio.note')" />

    @if ($errors->any())
        {{-- Geniş ekranda alan hatası formun yanında görünür; dar ekranda form aşağıda kalır. --}}
        <x-ui.alert tone="danger" :class="$errors->has('form') ? 'mb-6' : 'mb-6 lg:hidden'">{{ $errors->first() }}</x-ui.alert>
    @endif
    <p class="mb-6 text-sm lg:hidden"><a href="#ekle" class="font-medium text-accent underline underline-offset-2">{{ __('portfolio.form.title') }}</a></p>

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($empty)
                <section class="rounded-[4px] border border-rule bg-sheet p-6">
                    <h2 class="font-serif text-lg font-semibold text-ink">{{ __('portfolio.empty.title') }}</h2>
                    <p class="mt-2 max-w-prose text-sm text-ink-2">{{ __('portfolio.empty.text') }}</p>
                </section>
            @else
                <section aria-labelledby="deger-baslik">
                    <h2 id="deger-baslik" class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('portfolio.result.value') }}</h2>
                    <p class="figures mt-1 font-serif text-4xl font-semibold tracking-[-0.01em] break-words text-ink sm:text-5xl">{{ $money($p['value']) }}</p>
                    <p class="mt-1 text-sm text-ink-2">{{ __($stocks === [] ? 'portfolio.result.note' : 'stocks.portfolio.value') }}</p>
                    @if ($stale !== [])
                        <x-ui.alert tone="info" class="mt-3">{{ __('portfolio.result.stale', ['assets' => implode(', ', array_map(fn (string $s) => __('rates.symbols.'.$s), $stale))]) }}</x-ui.alert>
                    @endif
                    <dl class="figures mt-4 grid grid-cols-1 gap-x-8 gap-y-2 border-t border-rule pt-3 sm:max-w-lg">
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-sm text-ink-2">{{ __('portfolio.result.cost') }}</dt>
                            <dd class="font-semibold text-ink">{{ $money($p['cost']) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-sm text-ink-2">{{ __('portfolio.result.'.($p['gain'] < 0 ? 'loss' : 'gain')) }}</dt>
                            <dd class="text-right font-semibold {{ $tone($p['gain']) }}">{{ $money(abs($p['gain'])) }}@if ($p['points'] !== null) <span class="ml-1 text-sm font-normal">{{ AssetText::percent($p['points'], $locale) }}</span>@endif</dd>
                        </div>
                        @if ($p['realised'] !== 0)
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('portfolio.result.'.($p['realised'] < 0 ? 'realisedLoss' : 'realised')) }}</dt>
                                <dd class="font-semibold {{ $tone($p['realised']) }}">{{ $money(abs($p['realised'])) }}</dd>
                            </div>
                        @endif
                        @if ($dividends > 0)
                            @php
                                $return = $p['gain'] + $p['realised'] + $dividends;
                            @endphp
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('stocks.dividend.category') }}</dt>
                                <dd class="font-semibold text-income">{{ $money($dividends) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 border-t border-rule pt-2">
                                <dt class="text-sm font-medium text-ink">{{ __('stocks.dividend.'.($return < 0 ? 'returnLoss' : 'return')) }}</dt>
                                <dd class="font-semibold {{ $tone($return) }}">{{ $money(abs($return)) }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

                @if ($hasGold)
                <x-ui.sheet :title="__('portfolio.held.title')" id="eldekiler">
                    @if ($gold === [])
                        <p class="p-4 text-sm text-ink-2">{{ __('portfolio.held.none') }}</p>
                    @else
                        @include('portfolio.partials.held', ['held' => $gold])
                    @endif
                </x-ui.sheet>
                @endif

                @if ($stocks !== [])
                    <x-ui.sheet :title="__('stocks.title')" id="hisseler" class="scroll-mt-20">
                        @if (config('stocks.enabled') && $shares !== [])
                            <x-slot:aside><a href="{{ route('stocks.prices.edit') }}" class="shrink-0 text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.portfolio.update') }}</a></x-slot:aside>
                        @endif
                        @if ($oldPrices !== [])
                            <p class="border-b border-rule px-4 py-2.5 text-sm text-ink-2">{{ __('stocks.portfolio.old', ['stocks' => implode(', ', $oldPrices), 'days' => StockPortfolio::FRESH_DAYS]) }}</p>
                        @endif
                        @if ($shares === [])
                            <p class="p-4 text-sm text-ink-2">{{ __('stocks.portfolio.none') }}</p>
                        @else
                            @include('portfolio.partials.held', ['held' => $shares])
                        @endif
                        @if ($soldOut !== [])
                            <p class="flex flex-wrap gap-x-3 gap-y-1 border-t border-rule px-4 py-2.5 text-sm text-ink-2">
                                {{ __('stocks.portfolio.soldOut') }}
                                @foreach ($soldOut as $asset)
                                    <a href="{{ route('stocks.show', $asset->stockId) }}" class="underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ $asset->code }}</a>
                                @endforeach
                            </p>
                        @endif
                    </x-ui.sheet>
                @endif

                @if (count($p['days']) > 1)
                    <section aria-labelledby="zaman-baslik">
                        <h2 id="zaman-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('portfolio.chart.title') }}</h2>
                        <div class="mt-3 rounded-[4px] border border-rule bg-sheet p-4">
                            @unless ($masked)
                                @php
                                    $count = count($p['days']);
                                    $series = [
                                        ['label' => __('portfolio.chart.value'), 'key' => 'h-0.5 w-4 rounded-full bg-accent', 'dot' => 'bg-accent'],
                                        ['label' => __('portfolio.chart.cost'), 'key' => 'w-4 border-t-2 border-dashed border-ink-3', 'dot' => 'bg-ink-3'],
                                    ];
                                    $stops = array_map(fn (string $day, int $value, int $cost, int $i) => [
                                        'x' => ChartScale::x($i, $count), 'title' => $date($day), 'values' => [$money($value), $money($cost)],
                                        'dots' => [$p['scale']->y($value), $p['scale']->y($cost)],
                                        'notes' => [[__('portfolio.held.'.($value < $cost ? 'loss' : 'gain')), $money(abs($value - $cost))]],
                                    ], $p['days'], $p['values'], $p['costs'], array_keys($p['days']));
                                    $axis = array_map(fn (int $i) => [ChartScale::x($i, $count), $date($p['days'][$i], 'j M y')], ChartScale::marks($count, 3));
                                @endphp
                                <x-chart.legend :$series />
                                <x-chart.plot class="mt-3" height="h-52" :scale="$p['scale']" :label="__('portfolio.chart.title')" :$series :points="$stops" :labels="$axis" :tick="fn (int $v) => MoneyFormatter::compact($v, 'TRY', $locale)">
                                    <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" class="draw-line absolute inset-0 size-full overflow-visible" aria-hidden="true" focusable="false">
                                        <defs><linearGradient id="deger-dolgu" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--color-accent)" stop-opacity="0.22" /><stop offset="1" stop-color="var(--color-accent)" stop-opacity="0.03" /></linearGradient></defs>
                                        <polygon points="0,{{ $p['scale']->y(0) }} {{ $p['scale']->line($p['values']) }} 1000,{{ $p['scale']->y(0) }}" fill="url(#deger-dolgu)" />
                                        <polyline points="{{ $p['scale']->line($p['costs']) }}" fill="none" class="stroke-ink-3" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" stroke-dasharray="4 5" vector-effect="non-scaling-stroke" />
                                        <polyline points="{{ $p['scale']->line($p['values']) }}" fill="none" class="stroke-accent" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                                    </svg>
                                    <span class="pop pointer-events-none absolute left-full size-2.5 -translate-1/2 rounded-full ring-2 ring-sheet bg-accent" style="top: {{ $p['scale']->y($p['value']) / 10 }}%" aria-hidden="true"></span>
                                </x-chart.plot>
                            @endunless
                            <details @class(['mt-3' => ! $masked])>
                                <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('portfolio.chart.table') }}</summary>
                                <table class="figures mt-2 w-full text-xs sm:text-sm">
                                    <caption class="sr-only">{{ __('portfolio.chart.caption') }}</caption>
                                    <thead>
                                        <tr class="text-left text-xs text-ink-3">
                                            <th scope="col" class="py-1 font-medium">{{ __('portfolio.chart.date') }}</th>
                                            <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('portfolio.chart.cost') }}</th>
                                            <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('portfolio.chart.value') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-rule">
                                        @foreach (array_reverse($p['days'], true) as $k => $day)
                                            <tr>
                                                <th scope="row" class="py-1 text-left font-normal whitespace-nowrap text-ink-2">{{ $date($day, 'j M y') }}</th>
                                                <td class="py-1 pl-2 text-right text-ink-2">{{ $money($p['costs'][$k]) }}</td>
                                                <td class="py-1 pl-2 text-right font-medium text-ink">{{ $money($p['values'][$k]) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </details>
                        </div>
                        @unless ($p['exact'])
                            <p class="mt-2 text-xs text-ink-3">{{ __('portfolio.chart.approx') }}</p>
                        @endunless
                        @unless ($p['exactStocks'])
                            <p class="mt-2 text-xs text-ink-3">{{ __('stocks.portfolio.approx') }}</p>
                        @endunless
                    </section>
                @endif

                @if ($hasGold)
                <x-ui.sheet :title="__('portfolio.records.title')" id="kayitlar" class="scroll-mt-20">
                    @if (count($symbols) > 1)
                        <nav aria-label="{{ __('portfolio.records.filter') }}" class="flex flex-wrap gap-1 border-b border-rule px-4 py-2">
                            @foreach ([null, ...$symbols] as $s)
                                <a href="{{ route('portfolio.index', $s ? ['varlik' => $s->value] : []) }}#kayitlar" @if ($s === $filter) aria-current="true" @endif
                                    @class(['rounded-[3px] px-2.5 py-1 text-sm', 'bg-ink text-paper' => $s === $filter, 'text-ink-2 hover:text-ink' => $s !== $filter])>{{ $s ? __('rates.symbols.'.$s->value) : __('portfolio.records.all') }}</a>
                            @endforeach
                        </nav>
                    @endif
                    @if ($records->isEmpty())
                        <p class="p-4 text-sm text-ink-2">{{ __('portfolio.records.none') }}</p>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($records as $r)
                                @php
                                    $trade = $r->toTrade();
                                    $gain = $gains[$r->id] ?? null;
                                    $details = array_filter([
                                        $masked ? null : AssetText::quantity($r->quantity, $r->symbol, $locale).' × '.MarketRateText::price($r->price, $locale),
                                        $r->fee_minor > 0 ? __('portfolio.records.fee', ['amount' => $money($r->fee_minor)]) : null,
                                        $r->transfer_id !== null ? __('portfolio.records.linked') : null,
                                        $r->note,
                                    ]);
                                @endphp
                                <li class="flex items-start gap-3 px-4 py-2.5">
                                    <div class="min-w-0 flex-1 sm:flex sm:gap-3">
                                        <time datetime="{{ $trade->day }}" class="figures block w-20 shrink-0 pt-0.5 text-xs text-ink-3">{{ $date($trade->day) }}</time>
                                        <div class="min-w-0">
                                            <p class="text-sm text-ink">{{ __('portfolio.records.'.$r->side, ['asset' => __('rates.symbols.'.$r->symbol->value)]) }}</p>
                                            <p class="figures text-xs break-words text-ink-3">{{ implode(' · ', $details) }}</p>
                                        </div>
                                    </div>
                                    <p class="figures shrink-0 text-right text-sm text-ink">
                                        {{ $money(abs($trade->cash())) }}
                                        @if ($gain !== null)
                                            <span class="block text-xs {{ $tone($gain) }}">{{ __('portfolio.records.'.($gain < 0 ? 'loss' : 'gain'), ['amount' => $money(abs($gain))]) }}</span>
                                        @endif
                                    </p>
                                    <a href="{{ route('portfolio.edit', $r->id) }}" class="-mr-1.5 rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('portfolio.records.edit', ['date' => $date($trade->day)]) }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($records->hasPages())
                        <nav aria-label="{{ __('transactions.pagination.label') }}" class="flex items-center justify-between border-t border-rule px-4 py-2.5 text-sm">
                            @if ($records->previousPageUrl())<a href="{{ $records->previousPageUrl() }}#kayitlar" rel="prev" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.previous') }}</a>@else <span></span> @endif
                            <span class="figures text-ink-3">{{ __('transactions.pagination.pageOf', ['current' => $records->currentPage(), 'last' => $records->lastPage()]) }}</span>
                            @if ($records->nextPageUrl())<a href="{{ $records->nextPageUrl() }}#kayitlar" rel="next" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.next') }}</a>@else <span></span> @endif
                        </nav>
                    @endif
                </x-ui.sheet>
                @endif
            @endif

            @if ($stocks === [] && config('stocks.enabled'))
                <p class="max-w-prose text-sm text-ink-2">{{ __('stocks.portfolio.empty') }} <a href="{{ route('stocks.index') }}" class="text-accent underline underline-offset-2">{{ __('stocks.portfolio.find') }}</a></p>
            @endif
        </div>

        <aside class="space-y-8">
            <form id="ekle" method="POST" action="{{ route('portfolio.store') }}" class="scroll-mt-20 space-y-4" aria-labelledby="ekle-baslik" x-data="tradeForm">
                @csrf
                <x-form-once />
                <h2 id="ekle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('portfolio.form.title') }}</h2>
                @include('portfolio.partials.fields', ['trade' => null])
                @if ($foreign !== [])
                    <p class="text-xs text-ink-2">{{ __('portfolio.foreign', ['currencies' => implode(', ', $foreign)]) }}</p>
                @endif
                <x-ui.button>{{ __('portfolio.form.submit') }}</x-ui.button>
            </form>

            <section aria-labelledby="yontem-baslik" class="text-sm">
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('portfolio.method.title') }}</h2>
                @foreach (['average', 'value', 'networth', 'advice'] as $note)
                    <p class="mt-2 text-ink-2">{{ __('portfolio.method.'.$note) }}</p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

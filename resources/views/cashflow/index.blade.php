{{--
    Nakit akışı: süre ve birim seçimi (bağlantı), özet, güvenli harcama payı,
    sunucuda çizilen SVG grafik (olası aralık bandı, beklenen çizgi, sıfır
    çizgisi), erişilebilir haftalık tablo, planlanan kalemler ve yöntem notu.
    Gizlilik modunda grafik ve tutarlar gösterilmez.
--}}
@use('App\Http\Controllers\Web\CashflowController')
@use('App\Services\Planning\CashflowForecast')
@use('App\View\ChartScale')
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $f = $forecast;
    $cur = $currency;
    $money = fn (int $m) => MoneyFormatter::format($m, (string) $cur, $locale, $masked);
    $date = fn (string $d, string $fmt = 'j F') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $pill = 'rounded-[3px] px-3 py-1.5 text-sm';
@endphp
<x-layouts.app :title="__('cashflow.title')">
    <x-ui.page-header :title="__('cashflow.title')" :note="__('cashflow.note')" />

    @if ($f === null)
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('cashflow.empty.title') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('cashflow.empty.hint') }}</p>
                <x-ui.button variant="quiet" class="mt-4" :href="route('accounts.index').'#hesap-baslik'">{{ __('cashflow.empty.action') }}</x-ui.button>
            </div>
        </x-ui.sheet>
    @else
        <div class="mb-6 flex flex-wrap items-center gap-x-6 gap-y-3">
            <nav aria-label="{{ __('cashflow.range.label') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5">
                @foreach (CashflowController::RANGES as $r)
                    <a href="{{ route('cashflow.index', ['gun' => $r, 'birim' => $cur]) }}" @if ($r === $days) aria-current="page" @endif
                        @class([$pill, 'bg-ink text-paper' => $r === $days, 'text-ink-2 hover:text-ink' => $r !== $days])>{{ __('cashflow.range.days', ['days' => $r]) }}</a>
                @endforeach
            </nav>
            @if (count($currencies) > 1)
                <nav aria-label="{{ __('cashflow.currency') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5">
                    @foreach ($currencies as $c)
                        <a href="{{ route('cashflow.index', ['gun' => $days, 'birim' => $c]) }}" @if ($c === $cur) aria-current="page" @endif
                            @class([$pill, 'bg-ink text-paper' => $c === $cur, 'text-ink-2 hover:text-ink' => $c !== $cur])>{{ $c }}</a>
                    @endforeach
                </nav>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="space-y-8">
                @if (! $f['has_account'])
                    <x-ui.alert tone="info">{{ __('cashflow.noAccount', ['currency' => $cur]) }}</x-ui.alert>
                @elseif ($f['history_months'] < CashflowForecast::VARIABLE_MONTHS)
                    <x-ui.alert tone="info">{{ trans_choice('cashflow.history.short', $f['history_months'], ['count' => $f['history_months'], 'full' => CashflowForecast::VARIABLE_MONTHS]) }}</x-ui.alert>
                @endif
                <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="stat-tile rounded-[4px] border border-rule bg-sheet p-4">
                        <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cashflow.summary.start') }}</dt>
                        <dd class="mt-1 font-serif text-2xl font-semibold text-ink sm:text-xl 2xl:text-2xl">{{ $money($f['start_cash_minor']) }}</dd>
                        @if ($f['start_cash_minor'] > $f['start_minor'])<dd class="mt-0.5 text-xs text-ink-3">{{ __('cashflow.summary.cardDebt', ['amount' => $money($f['start_cash_minor'] - $f['start_minor'])]) }}</dd>@endif
                    </div>
                    <div class="stat-tile rounded-[4px] border border-rule bg-sheet p-4">
                        <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cashflow.summary.end', ['date' => $date(end($f['points'])['date'])]) }}</dt>
                        <dd class="mt-1 font-serif text-2xl font-semibold text-ink sm:text-xl 2xl:text-2xl">{{ $money($f['end_minor']['expected']) }}</dd>
                        <dd class="mt-0.5 text-xs text-ink-3">{{ __('cashflow.summary.endRange', ['low' => $money($f['end_minor']['low']), 'high' => $money($f['end_minor']['high'])]) }}</dd>
                        @if ($f['card_debt_after_minor'] > 0)<dd class="mt-0.5 text-xs text-ink-3">{{ __('cashflow.summary.cardAfter', ['amount' => $money($f['card_debt_after_minor']), 'net' => $money($f['end_minor']['expected'] - $f['card_debt_after_minor'])]) }}</dd>@endif
                    </div>
                    <div @class(['stat-tile rounded-[4px] border p-4', 'border-accent bg-accent/5' => $chart['safe'] > 0, 'border-danger bg-danger-wash' => $chart['safe'] === 0])>
                        <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('web.cashflow.safe') }}</dt>
                        <dd class="mt-1 font-serif text-2xl font-semibold text-ink sm:text-xl 2xl:text-2xl">{{ $money($chart['safe']) }}</dd>
                        <dd class="mt-0.5 text-xs text-ink-2">{{ $chart['safe'] > 0 ? __('web.cashflow.safeNote', ['days' => $days]) : __('web.cashflow.safeZero') }}</dd>
                    </div>
                </dl>

                @if ($f['lowest']['minor'] < 0)
                    <x-ui.alert tone="danger">{{ __('cashflow.warning.negative', ['date' => $date($f['lowest']['date']), 'amount' => $money($f['lowest']['minor'])]) }}
                        @if ($chart['firstNegative']) {{ __('web.cashflow.firstNegative', ['date' => $date($chart['firstNegative'])]) }}@endif
                    </x-ui.alert>
                @else
                    <p class="text-sm text-ink-2">{{ __('cashflow.warning.low', ['date' => $date($f['lowest']['date']), 'amount' => $money($f['lowest']['minor'])]) }}</p>
                @endif

                @unless ($masked)
                    @php
                        $below = $chart['scale']->ticks[0] < 0;
                        $series = [
                            ['label' => __('cashflow.chart.expected'), 'key' => 'h-0.5 w-4 rounded-full bg-accent', 'dot' => 'bg-accent'],
                            ['label' => __('cashflow.chart.band'), 'key' => 'h-2.5 w-4 rounded-[2px] bg-accent/25'],
                        ];
                        $planned = [];
                        foreach ($f['items'] as $item) {
                            $planned[$item['date']][] = [DebtText::planned($item['source'], $item['title']), ($item['type'] === 'income' ? '+' : '−').$money($item['amount_minor'])];
                        }
                        $stops = array_map(fn (array $p) => [
                            'x' => $chart['x'][$p['date']], 'title' => $date($p['date']),
                            'values' => [$money($p['expected_minor']), $money($p['low_minor']).' – '.$money($p['high_minor'])],
                            'dots' => [$chart['scale']->y($p['expected_minor'])], 'notes' => $planned[$p['date']] ?? [],
                        ], $f['points']);
                        $axis = array_map(fn (int $i) => [ChartScale::x($i, count($stops)), $i === 0 ? __('cashflow.chart.today') : $date($f['points'][$i]['date'], 'j M')], ChartScale::marks(count($stops), 4));
                        $last = $f['points'][count($f['points']) - 1]['expected_minor'];
                    @endphp
                    <figure class="rounded-[4px] border border-rule bg-sheet p-4">
                        <figcaption class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="font-serif text-lg font-semibold text-ink">{{ __('cashflow.chart.title') }}</span>
                            <x-chart.legend :series="$below ? [...$series, ['label' => __('cashflow.chart.zero'), 'key' => 'w-4 border-t-2 border-dashed border-danger']] : $series" />
                        </figcaption>
                        <x-chart.plot class="mt-3" height="h-60" :scale="$chart['scale']" :label="__('cashflow.chart.title')" :$series :points="$stops" :labels="$axis" :tick="fn (int $v) => MoneyFormatter::compact($v, (string) $cur, $locale)">
                            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" class="draw-line absolute inset-0 size-full overflow-visible" aria-hidden="true" focusable="false">
                                <defs><linearGradient id="tahmin-dolgu" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--color-accent)" stop-opacity="0.22" /><stop offset="1" stop-color="var(--color-accent)" stop-opacity="0.03" /></linearGradient></defs>
                                <polygon points="0,{{ $chart['scale']->y(0) }} {{ $chart['expected'] }} 1000,{{ $chart['scale']->y(0) }}" fill="url(#tahmin-dolgu)" />
                                <polygon points="{{ $chart['band'] }}" class="fill-accent/25" />
                                @if ($below)
                                    <line x1="0" x2="1000" y1="{{ $chart['scale']->y(0) }}" y2="{{ $chart['scale']->y(0) }}" class="stroke-danger" stroke-width="1.5" stroke-dasharray="6 6" vector-effect="non-scaling-stroke" />
                                @endif
                                <polyline points="{{ $chart['expected'] }}" fill="none" class="stroke-accent" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                            </svg>
                            {{-- Planlı kalemi olan günler tabanda küçük bir çentikle belli olur; kalemler değer kutusundadır. --}}
                            @foreach (array_keys($planned) as $day)
                                @isset($chart['x'][$day])
                                    <span class="pop absolute bottom-0 h-1.5 w-0.5 -translate-x-1/2 rounded-full bg-ink-2" style="left: {{ $chart['x'][$day] / 10 }}%" aria-hidden="true"></span>
                                @endisset
                            @endforeach
                            <span class="pop pointer-events-none absolute left-full size-2.5 -translate-1/2 rounded-full ring-2 ring-sheet bg-accent" style="top: {{ $chart['scale']->y($last) / 10 }}%" aria-hidden="true"></span>
                        </x-chart.plot>
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('web.cashflow.weeklyCaption') }}</summary>
                            <div class="overflow-x-auto"><table class="figures mt-2 w-full text-sm">
                                <caption class="sr-only">{{ __('cashflow.chart.caption') }}</caption>
                                <thead>
                                    <tr class="text-left text-xs text-ink-3">
                                        <th scope="col" class="py-1 font-medium">{{ __('cashflow.chart.date') }}</th>
                                        <th scope="col" class="py-1 text-right font-medium">{{ __('cashflow.chart.low') }}</th>
                                        <th scope="col" class="py-1 text-right font-medium">{{ __('cashflow.chart.expected') }}</th>
                                        <th scope="col" class="py-1 text-right font-medium">{{ __('cashflow.chart.high') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rule">
                                    @foreach ($chart['weekly'] as $p)
                                        <tr>
                                            <th scope="row" class="py-1 text-left font-normal text-ink-2">{{ $date($p['date'], 'j M') }}</th>
                                            <td class="py-1 text-right text-ink-2">{{ $money($p['low_minor']) }}</td>
                                            <td @class(['py-1 text-right font-medium', 'text-danger' => $p['expected_minor'] < 0, 'text-ink' => $p['expected_minor'] >= 0])>{{ $money($p['expected_minor']) }}</td>
                                            <td class="py-1 text-right text-ink-2">{{ $money($p['high_minor']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table></div>
                        </details>
                    </figure>
                @endunless

                @if ($f['card_payments'] !== [])
                    <x-ui.sheet :title="__('cashflow.cards.title')" id="kart-odemeleri">
                        <ul class="divide-y divide-rule">
                            @foreach ($f['card_payments'] as $p)
                                <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                    <time datetime="{{ $p['date'] }}" class="figures w-16 shrink-0 text-xs text-ink-3">{{ $date($p['date'], 'j M') }}</time>
                                    <span class="min-w-0 flex-1 break-words text-ink">{{ $p['title'] }}@if ($p['estimated'])<span class="ml-2 text-xs text-ink-3">{{ __('cashflow.cards.estimated') }}</span>@endif</span>
                                    <x-ui.amount :minor="$p['amount_minor']" :currency="$cur" kind="expense" />
                                </li>
                            @endforeach
                        </ul>
                    </x-ui.sheet>
                @endif

                <x-ui.sheet :title="__('cashflow.items.title')" id="kalemler">
                    @if ($f['items'] === [])
                        <div class="p-4 text-sm text-ink-2">
                            {{ __('cashflow.items.empty') }}
                            <a href="{{ route('recurring.index') }}#kural-baslik" class="ml-1 font-medium text-accent underline underline-offset-2">{{ __('cashflow.items.emptyAction') }}</a>
                        </div>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($f['items'] as $item)
                                <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                    <time datetime="{{ $item['date'] }}" class="figures w-16 shrink-0 text-xs text-ink-3">{{ $date($item['date'], 'j M') }}</time>
                                    <span class="min-w-0 flex-1 break-words text-ink">{{ DebtText::planned($item['source'], $item['title']) }}@if ($item['on_card'])<span class="ml-2 text-xs text-ink-3">{{ __('cashflow.items.onCard') }}</span>@endif</span>
                                    <x-ui.amount :minor="$item['amount_minor']" :currency="$cur" :kind="$item['type']" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.sheet>
            </div>

            <aside class="side-column space-y-6 text-sm">
                <dl class="figures grid grid-cols-[1fr_auto] gap-y-1.5">
                    <dt class="text-ink-2">{{ __('cashflow.summary.plannedIncome') }}</dt><dd class="text-right text-income">{{ $money($f['planned_income_minor']) }}</dd>
                    <dt class="text-ink-2">{{ __('cashflow.summary.plannedExpense') }}</dt><dd class="text-right text-ink">{{ $money($f['planned_expense_minor']) }}</dd>
                    <dt class="text-ink-2">{{ __('cashflow.summary.expectedExpense') }}</dt><dd class="text-right text-ink">{{ $money($f['expected_expense_minor']) }}</dd>
                    <dt class="text-ink-2">{{ __('cashflow.summary.variable') }}</dt><dd class="text-right text-ink">{{ $money($f['daily_variable_minor']['expected']) }}</dd>
                    <dd class="col-span-2 text-right text-xs text-ink-3">{{ __('cashflow.summary.variableRange', ['low' => $money($f['daily_variable_minor']['low']), 'high' => $money($f['daily_variable_minor']['high'])]) }}</dd>
                    <dt class="text-ink-2">{{ __('cashflow.history.label') }}</dt><dd class="text-right text-ink">{{ trans_choice('cashflow.history.months', $f['history_months'], ['count' => $f['history_months']]) }}</dd>
                </dl>
                <section aria-labelledby="yontem-baslik">
                    <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cashflow.method.title') }}</h2>
                    <p class="mt-2 text-ink-2">{{ __('cashflow.method.body') }}</p>
                    <p class="mt-2 text-ink-2">{{ __('cashflow.method.card') }}</p>
                    <p class="mt-2 text-ink-2">{{ __('cashflow.method.irregular') }}</p>
                    <p class="mt-2 text-ink-2">{{ __('cashflow.method.limits') }}</p>
                </section>
            </aside>
        </div>
    @endif
</x-layouts.app>

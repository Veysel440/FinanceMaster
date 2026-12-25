{{--
    Raporlar: dönem seçimi (bağlantı + özel aralık formu), önceki eşit süreli
    dönemle kıyaslı özet, kategori dağılımı, en çok artan/azalan kategori ve
    son 12 ayın gelir-gider çubukları (erişilebilir tablo eşliğinde).
--}}
@use('App\Domain\Money\Currency')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $d = fn ($date, string $fmt = 'j M Y') => $date->locale($locale)->translatedFormat($fmt);
    $t = $report['totals'];
    $pill = 'rounded-[3px] px-3 py-1.5 text-sm';
    $labels = ['hafta' => __('reports.periods.weekly'), 'ay' => __('reports.periods.monthly'), 'yil' => __('reports.periods.yearly')];
    $keep = fn (array $extra) => array_filter([...['birim' => $currency !== auth()->user()->currency ? $currency : null], ...$extra]);
    // Değişim satırı: gider için artış kötü, gelir için iyi.
    $delta = function (int $now, int $before) {
        if ($before === 0) {
            return $now === 0 ? null : __('web.reports.newThisPeriod');
        }
        $pct = \App\Services\Insights\PeriodReport::change($now, $before);

        return match (true) {
            $pct === 0 => __('web.reports.same'),
            $pct > 0 => __('web.reports.up', ['pct' => $pct]),
            default => __('web.reports.down', ['pct' => -$pct]),
        };
    };
    $trendMax = max(1, ...array_map(fn ($m) => max($m['income'], $m['expense']), $report['trend']));
@endphp
<x-layouts.app :title="__('reports.title')">
    <x-ui.page-header :title="__('reports.title')" />

    <div class="mb-6 flex flex-wrap items-end gap-x-6 gap-y-3">
        <nav aria-label="{{ __('reports.periodGroup') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5">
            @foreach ($labels as $key => $label)
                <a href="{{ route('reports.index', $keep(['donem' => $key === 'ay' ? null : $key])) }}" @if ($slug === $key) aria-current="page" @endif
                    @class([$pill, 'bg-ink text-paper' => $slug === $key, 'text-ink-2 hover:text-ink' => $slug !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-end gap-2" aria-label="{{ __('web.reports.custom') }}">
            <input type="hidden" name="donem" value="ozel">
            @if ($currency !== auth()->user()->currency)<input type="hidden" name="birim" value="{{ $currency }}">@endif
            <label class="text-xs text-ink-3">{{ __('web.reports.from') }}
                <input type="date" name="bas" required value="{{ $window['start']->toDateString() }}" class="mt-1 block rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-sm text-ink">
            </label>
            <label class="text-xs text-ink-3">{{ __('web.reports.to') }}
                <input type="date" name="bit" required value="{{ $window['end']->toDateString() }}" class="mt-1 block rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-sm text-ink">
            </label>
            <x-ui.button type="submit" variant="quiet" @class(['ring-2 ring-ink' => $slug === 'ozel'])>{{ __('web.reports.show') }}</x-ui.button>
        </form>
        <form method="GET" action="{{ route('reports.index') }}" class="ml-auto flex items-end gap-2" x-data="submitOnChange">
            @if ($slug !== 'ay')<input type="hidden" name="donem" value="{{ $slug }}">@endif
            @if ($slug === 'ozel')
                <input type="hidden" name="bas" value="{{ $window['start']->toDateString() }}">
                <input type="hidden" name="bit" value="{{ $window['end']->toDateString() }}">
            @endif
            <label class="text-xs text-ink-3">{{ __('cashflow.currency') }}
                <select name="birim" x-on:change="submit" class="mt-1 block rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-sm text-ink">
                    @foreach (Currency::codes() as $c)
                        <option value="{{ $c }}" @selected($c === $currency)>{{ $c }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><x-ui.button type="submit" variant="quiet">{{ __('web.reports.show') }}</x-ui.button></noscript>
        </form>
    </div>

    <p class="text-sm text-ink-2">
        <span class="font-medium text-ink">{{ __('web.reports.range', ['from' => $d($window['start']), 'to' => $d($window['end'])]) }}</span>
        <span class="text-ink-3"> · {{ __('web.reports.compare', ['from' => $d($window['prevStart']), 'to' => $d($window['prevEnd'])]) }}</span>
    </p>

    <dl class="figures mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([['income', $t['income'], $t['prevIncome'], 'text-income'], ['expense', $t['expense'], $t['prevExpense'], 'text-ink'], ['net', $t['net'], $t['prevNet'], $t['net'] < 0 ? 'text-danger' : 'text-ink']] as [$key, $now, $before, $tone])
            <div class="rounded-[4px] border border-rule bg-sheet p-4">
                <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('web.reports.'.$key) }}</dt>
                <dd class="mt-1 font-serif text-2xl font-semibold {{ $tone }}">{{ $money($now) }}</dd>
                @unless ($masked)
                    @if ($key === 'net')
                        <dd class="mt-0.5 text-xs text-ink-3">{{ __('web.reports.prevNet', ['amount' => $money($before)]) }}</dd>
                    @elseif ($line = $delta($now, $before))
                        <dd class="mt-0.5 text-xs text-ink-3">{{ $line }}</dd>
                    @endif
                @endunless
            </div>
        @endforeach
        <div class="rounded-[4px] border border-rule bg-sheet p-4">
            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('web.reports.savingRate') }}</dt>
            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $masked ? '••' : ($t['savingRate'] === null ? __('web.reports.noIncome') : '%'.$t['savingRate']) }}</dd>
        </div>
    </dl>

    @if ($report['otherCurrency'] > 0)
        <p class="mt-3 text-xs text-ink-3">{{ trans_choice('web.reports.otherCurrency', $report['otherCurrency'], ['count' => $report['otherCurrency']]) }}</p>
    @endif

    <p class="mt-3 text-sm"><a href="{{ route('expense-classes.index') }}" class="text-accent underline-offset-2 hover:underline">{{ __('expenses.link') }}</a></p>

    <div class="mt-8 grid grid-cols-1 gap-8 xl:grid-cols-2">
        <x-ui.sheet :title="__('reports.byCategory')">
            @if ($report['categories'] === [])
                <p class="p-4 text-sm text-ink-3">{{ __('web.reports.empty', ['currency' => $currency]) }}</p>
            @else
                @if (! $masked && ($report['rising'] || $report['falling']))
                    <ul class="space-y-0.5 border-b border-rule px-4 py-3 text-sm text-ink-2">
                        @if ($report['rising'])<li>{{ __('web.reports.rising', ['name' => $report['rising']['name'], 'amount' => $money($report['rising']['delta'])]) }}</li>@endif
                        @if ($report['falling'])<li>{{ __('web.reports.falling', ['name' => $report['falling']['name'], 'amount' => $money(-$report['falling']['delta'])]) }}</li>@endif
                    </ul>
                @endif
                <div class="@container"><table class="figures w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-ink-3">
                            <th scope="col" class="w-full py-2 pr-1 pl-4 font-medium @md:w-auto">{{ __('web.reports.category') }}</th>
                            <th scope="col" class="py-2 pl-2 text-right font-medium @xs:pr-2">{{ __('web.reports.amount') }}</th>
                            <th scope="col" class="hidden w-28 px-2 py-2 font-medium @md:table-cell">{{ __('web.reports.share') }}</th>
                            <th scope="col" class="py-2 pr-4 pl-2 text-right font-medium">{{ __('web.reports.change') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($report['categories'] as $c)
                            <tr>
                                <th scope="row" class="max-w-0 py-2 pr-1 pl-4 text-left font-normal text-ink"><span class="block truncate">{{ $c['name'] }}</span><span class="block text-xs text-ink-3 @md:hidden"><span class="sr-only">{{ __('web.reports.share') }}: </span>{{ MoneyFormatter::percent($c['share'], $locale) }}</span></th>
                                <td class="py-2 pl-2 text-right whitespace-nowrap text-ink @xs:pr-2">{{ $money($c['minor']) }}</td>
                                <td class="hidden px-2 py-2 @md:table-cell">
                                    <span class="flex items-center gap-2">
                                        <span class="h-1.5 flex-1 rounded-full bg-paper-2" aria-hidden="true"><span class="block h-full rounded-full bg-accent" style="width: {{ $c['share'] }}%"></span></span>
                                        <span class="w-9 text-right text-xs text-ink-2">{{ MoneyFormatter::percent($c['share'], $locale) }}</span>
                                    </span>
                                </td>
                                <td @class(['py-2 pr-4 pl-2 text-right text-xs', 'text-danger' => ($c['change'] ?? 0) > 0, 'text-income' => ($c['change'] ?? 0) < 0, 'text-ink-3' => ($c['change'] ?? 0) === 0])>
                                    @if ($masked) •• @elseif ($c['change'] === null) {{ __('web.reports.new') }} @else {{ MoneyFormatter::percent($c['change'], $locale, signed: true) }} @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-ui.sheet>

        <x-ui.sheet :title="__('reports.monthlyTrend')">
            <div class="p-4">
                @unless ($masked)
                    <div class="flex h-44 items-end gap-1.5" aria-hidden="true">
                        @foreach ($report['trend'] as $m)
                            <div class="flex h-full min-w-0 flex-1 flex-col justify-end">
                                <div class="flex flex-1 items-end gap-px">
                                    <span class="flex-1 rounded-t-[2px] bg-income/70" style="height: {{ $m['income'] > 0 ? max(2, intdiv($m['income'] * 100, $trendMax)) : 0 }}%"></span>
                                    <span class="flex-1 rounded-t-[2px] bg-ink-2/70" style="height: {{ $m['expense'] > 0 ? max(2, intdiv($m['expense'] * 100, $trendMax)) : 0 }}%"></span>
                                </div>
                                <span class="mt-1 text-center text-[0.6rem] text-ink-3 sm:text-[0.65rem]">{{ $d($m['month'], 'M') }}</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-2 flex gap-4 text-xs text-ink-2">
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-income/70" aria-hidden="true"></span>{{ __('web.reports.income') }}</span>
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-ink-2/70" aria-hidden="true"></span>{{ __('web.reports.expense') }}</span>
                    </p>
                @endunless
                <details @class(['mt-3' => ! $masked]) @if ($masked) open @endif>
                    <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('web.reports.trendCaption') }}</summary>
                    <table class="figures mt-2 w-full text-sm">
                        <caption class="sr-only">{{ __('reports.last12Months') }}</caption>
                        <thead>
                            <tr class="text-left text-xs text-ink-3">
                                <th scope="col" class="py-1 font-medium">{{ __('web.reports.month') }}</th>
                                <th scope="col" class="py-1 text-right font-medium">{{ __('web.reports.income') }}</th>
                                <th scope="col" class="py-1 text-right font-medium">{{ __('web.reports.expense') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach (array_reverse($report['trend']) as $m)
                                <tr>
                                    <th scope="row" class="py-1 text-left font-normal text-ink-2">{{ $d($m['month'], 'F Y') }}</th>
                                    <td class="py-1 text-right text-income">{{ $money($m['income']) }}</td>
                                    <td class="py-1 text-right text-ink">{{ $money($m['expense']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            </div>
        </x-ui.sheet>
    </div>
</x-layouts.app>

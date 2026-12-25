{{--
    Yıl özeti: seçilen yılın geliri, gideri, öne çıkan ayları, kategorileri ve en
    büyük harcamaları; önceki yılla kıyaslı. Sayılar sunucuda, tek para biriminde.
--}}
@use('App\Domain\Money\Currency')
@use('App\Services\Insights\PeriodReport')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $d = fn ($date, string $fmt = 'j M Y') => \Carbon\CarbonImmutable::parse($date)->locale($locale)->translatedFormat($fmt);
    $t = $report['totals'];
    $percent = fn (int $n) => MoneyFormatter::percent($n, $locale);
    $change = function (int $now, int $before) use ($percent) {
        $pct = PeriodReport::change($now, $before);

        return $pct === null ? null : ($pct === 0 ? __('web.reports.same') : __($pct > 0 ? 'year.up' : 'year.down', ['pct' => $percent(abs($pct))]));
    };
    $max = max(1, ...array_map(fn ($m) => max($m['income'], $m['expense']), $months));
    $select = 'mt-1 block rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-sm text-ink';
@endphp
<x-layouts.app :title="__('year.title', ['year' => $year])">
    <x-ui.page-header :title="__('year.title', ['year' => $year])" :note="$year === $today->year ? __('year.soFar', ['date' => $d($window['end'], 'j F')]) : null">
        <x-slot:action>
            <form method="GET" action="{{ route('year-review.index') }}" class="flex items-end gap-2" x-data="submitOnChange">
                <label class="text-xs text-ink-3">{{ __('year.year') }}
                    <select name="yil" x-on:change="submit" class="{{ $select }}">
                        @foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
                    </select>
                </label>
                <label class="text-xs text-ink-3">{{ __('cashflow.currency') }}
                    <select name="birim" x-on:change="submit" class="{{ $select }}">
                        @foreach (Currency::codes() as $c)<option value="{{ $c }}" @selected($c === $currency)>{{ $c }}</option>@endforeach
                    </select>
                </label>
                <noscript><x-ui.button type="submit" variant="quiet">{{ __('web.reports.show') }}</x-ui.button></noscript>
            </form>
        </x-slot:action>
    </x-ui.page-header>

    @if ($report['otherCurrency'] > 0)
        <p class="mb-4 text-xs text-ink-3">{{ trans_choice('web.reports.otherCurrency', $report['otherCurrency'], ['count' => $report['otherCurrency']]) }}</p>
    @endif

    @if ($t['income'] === 0 && $t['expense'] === 0)
        <x-ui.sheet><p class="p-6 text-sm text-ink-2">{{ __('year.empty', ['year' => $year, 'currency' => $currency]) }}</p></x-ui.sheet>
    @else
        <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([['income', $t['income'], $change($t['income'], $t['prevIncome']), 'text-income'], ['expense', $t['expense'], $change($t['expense'], $t['prevExpense']), 'text-ink'], ['net', $t['net'], null, $t['net'] < 0 ? 'text-danger' : 'text-ink']] as [$key, $now, $line, $tone])
                <div class="rounded-[4px] border border-rule bg-sheet p-4">
                    <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('year.'.$key) }}</dt>
                    <dd class="mt-1 font-serif text-2xl font-semibold {{ $tone }}">{{ $money($now) }}</dd>
                    @if ($line !== null && ! $masked)<dd class="mt-0.5 text-xs text-ink-3">{{ $line }}</dd>@endif
                </div>
            @endforeach
            <div class="rounded-[4px] border border-rule bg-sheet p-4">
                <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('web.reports.savingRate') }}</dt>
                <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $masked ? '••' : ($t['savingRate'] === null ? __('web.reports.noIncome') : $percent($t['savingRate'])) }}</dd>
            </div>
        </dl>
        <p class="mt-2 text-xs text-ink-3">{{ __('year.compared', ['from' => $d($window['prevStart']), 'to' => $d($window['prevEnd'])]) }}</p>

        <ul class="mt-6 space-y-1 text-[1.02rem] leading-relaxed text-ink-2">
            @if ($costliest && $costliest['expense'] > 0)<li>{{ __('year.costliest', ['month' => $d($costliest['month'], 'F'), 'amount' => $money($costliest['expense'])]) }}</li>@endif
            @if ($best && $best['income'] > $best['expense'])<li>{{ __('year.best', ['month' => $d($best['month'], 'F'), 'amount' => $money($best['income'] - $best['expense'])]) }}</li>@endif
            @if ($recurring > 0)<li>{{ __('year.recurring', ['amount' => $money($recurring)]) }} <a href="{{ route('subscriptions.index') }}" class="text-accent underline underline-offset-2">{{ __('subscriptions.title') }}</a></li>@endif
        </ul>

        <div class="mt-8 grid grid-cols-1 gap-8 xl:grid-cols-2">
            <x-ui.sheet :title="__('year.months')">
                <div class="p-4">
                    @unless ($masked)
                        <div class="mb-4 flex h-40 items-end gap-1.5" aria-hidden="true">
                            @foreach ($months as $m)
                                <div class="flex h-full min-w-0 flex-1 items-end gap-px">
                                    <span class="flex-1 rounded-t-[2px] bg-income/70" style="height: {{ $m['income'] > 0 ? max(2, intdiv($m['income'] * 100, $max)) : 0 }}%"></span>
                                    <span class="flex-1 rounded-t-[2px] bg-ink-2/70" style="height: {{ $m['expense'] > 0 ? max(2, intdiv($m['expense'] * 100, $max)) : 0 }}%"></span>
                                </div>
                            @endforeach
                        </div>
                    @endunless
                    <table class="figures w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-ink-3">
                                <th scope="col" class="py-1 font-medium">{{ __('web.reports.month') }}</th>
                                <th scope="col" class="py-1 text-right font-medium"><span class="mr-1.5 inline-block size-2.5 rounded-[2px] bg-income/70" aria-hidden="true"></span>{{ __('web.reports.income') }}</th>
                                <th scope="col" class="py-1 text-right font-medium"><span class="mr-1.5 inline-block size-2.5 rounded-[2px] bg-ink-2/70" aria-hidden="true"></span>{{ __('web.reports.expense') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($months as $m)
                                <tr>
                                    <th scope="row" class="py-1 text-left font-normal text-ink-2">{{ $d($m['month'], 'F') }}</th>
                                    <td class="py-1 text-right text-income">{{ $money($m['income']) }}</td>
                                    <td class="py-1 text-right text-ink">{{ $money($m['expense']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.sheet>

            <div class="space-y-8">
                @if ($report['categories'] !== [])
                    <x-ui.sheet :title="__('year.categories')">
                        <ul class="figures divide-y divide-rule text-sm">
                            @foreach (array_slice($report['categories'], 0, 8) as $c)
                                <li class="flex items-baseline justify-between gap-4 px-4 py-2">
                                    <span class="min-w-0 truncate text-ink">{{ $c['name'] }} <span class="text-xs text-ink-3">{{ $percent($c['share']) }}</span></span>
                                    <span class="text-right whitespace-nowrap text-ink">{{ $money($c['minor']) }}@if (! $masked && ($line = $change($c['minor'], $c['prev'])) !== null)<span class="block text-xs text-ink-3">{{ $line }}</span>@endif</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-ui.sheet>
                @endif
                @if ($biggest !== [])
                    <x-ui.sheet :title="__('year.biggest')">
                        <ol class="figures divide-y divide-rule text-sm">
                            @foreach ($biggest as $b)
                                <li class="flex items-baseline justify-between gap-4 px-4 py-2">
                                    <span class="min-w-0"><span class="block truncate text-ink">{{ $b['description'] ?: $b['category'] }}</span><span class="text-xs text-ink-3">{{ $d($b['date'], 'j F') }}@if ($b['category'] && $b['description']) · {{ $b['category'] }}@endif</span></span>
                                    <span class="whitespace-nowrap text-ink">{{ $money($b['minor']) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </x-ui.sheet>
                @endif
            </div>
        </div>
    @endif
</x-layouts.app>

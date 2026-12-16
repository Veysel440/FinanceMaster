{{--
    Enflasyon: kişisel oran ve resmî TÜFE, sepeti en çok pahalandıran grup,
    aylık seyir (çubuk + tablo), sepet (kategori → TÜFE grubu seçimi), alım
    gücü ve gelir eşiği, hedefler ve gelecek ayın bütçe önerileri.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@use('Carbon\CarbonImmutable')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $pct = fn (float $v, int $d = 1) => $locale === 'tr' ? '%'.number_format($v, $d, ',', '.') : number_format($v, $d).'%';
    $points = fn (float $v) => number_format(abs($v), 1, $locale === 'tr' ? ',' : '.', $locale === 'tr' ? '.' : ',');
    $month = fn (string $ym, string $fmt = 'M Y') => CarbonImmutable::createFromFormat('!Y-m', $ym)->locale($locale)->translatedFormat($fmt);
    $status = $p['status'] ?? 'no_data';
    $lead = $p['personal'] ?? null;
    $official = $p['official'] ?? null;
@endphp
<x-layouts.app :title="__('inflation.title')">
    <x-ui.page-header :title="__('inflation.title')" :note="__('inflation.note')" />

    @if ($status === 'no_data')
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('inflation.noData.title') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('inflation.noData.hint') }}</p>
            </div>
        </x-ui.sheet>
    @else
        <p class="mb-4 text-sm text-ink-2">{{ trans_choice('inflation.window', $p['months'], ['from' => $month($p['from']), 'to' => $month($p['period']), 'months' => $p['months']]) }}</p>

        @if ($status === 'insufficient')
            <x-ui.alert tone="info" class="mb-6">{{ __('inflation.insufficient.title') }}. {{ trans_choice('inflation.insufficient.hint', $p['expense_months'], ['min' => \App\Services\Inflation\InflationCalculator::MIN_EXPENSE_MONTHS, 'months' => $p['expense_months']]) }}</x-ui.alert>
        @endif

        <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2">
            @if ($lead)
                <div class="rounded-[4px] border border-accent bg-accent/5 p-5">
                    <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('inflation.headline.personal') }}</dt>
                    <dd class="mt-1 font-serif text-4xl font-semibold text-ink">{{ $pct($lead['change']) }}</dd>
                    <dd class="mt-1 text-xs text-ink-2">{{ __('inflation.headline.annualized', ['value' => number_format($lead['annualized'], 1, $locale === 'tr' ? ',' : '.', '')]) }}</dd>
                </div>
            @endif
            <div class="rounded-[4px] border border-rule bg-sheet p-5">
                <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('inflation.headline.official') }}</dt>
                <dd class="mt-1 font-serif text-4xl font-semibold text-ink-2">{{ $pct($official['change']) }}</dd>
                <dd class="mt-1 text-xs text-ink-2">{{ __('inflation.headline.annualized', ['value' => number_format($official['annualized'], 1, $locale === 'tr' ? ',' : '.', '')]) }}</dd>
            </div>
        </dl>

        @if ($lead)
            @php $diff = round($lead['change'] - $official['change'], 1); @endphp
            <p class="mt-4 text-sm text-ink">
                {{ $diff > 0 ? __('inflation.headline.higher', ['points' => $points($diff)]) : ($diff < 0 ? __('inflation.headline.lower', ['points' => $points($diff)]) : __('inflation.headline.same')) }}
                @if (($p['groups'][0]['contribution'] ?? 0) > 0)
                    {{ __('web.inflation.driver', ['group' => __('inflation.groups.'.$p['groups'][0]['group']), 'points' => __('inflation.basket.points', ['value' => $points($p['groups'][0]['contribution'])])]) }}
                @endif
            </p>
        @else
            <p class="mt-4 text-sm text-ink-2">{{ __('web.inflation.officialOnly') }}</p>
        @endif

        @if ($status === 'ok')
            <div class="mt-8 grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div class="space-y-8">
                    @php $max = max(0.1, ...array_map(fn ($s) => max(abs($s['personal']), abs($s['official'])), $p['series'])); @endphp
                    <x-ui.sheet :title="__('inflation.chart.title')">
                        <div class="p-4">
                            <div class="flex h-40 items-end gap-1 sm:gap-2" aria-hidden="true">
                                @foreach ($p['series'] as $s)
                                    <div class="flex h-full min-w-0 flex-1 flex-col justify-end">
                                        <div class="flex flex-1 items-end gap-px">
                                            <span class="flex-1 rounded-t-[2px] bg-accent" style="height: {{ max(0, (int) round($s['personal'] / $max * 100)) }}%"></span>
                                            <span class="flex-1 rounded-t-[2px] bg-ink-3/60" style="height: {{ max(0, (int) round($s['official'] / $max * 100)) }}%"></span>
                                        </div>
                                        <span class="mt-1 text-center text-[0.6rem] text-ink-3 sm:text-[0.65rem]">{{ $month($s['period'], 'M') }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <p class="mt-2 flex gap-4 text-xs text-ink-2">
                                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-accent" aria-hidden="true"></span>{{ __('inflation.chart.personal') }}</span>
                                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-ink-3/60" aria-hidden="true"></span>{{ __('inflation.chart.official') }}</span>
                            </p>
                            <details class="mt-3">
                                <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('inflation.chart.caption') }}</summary>
                                <table class="figures mt-2 w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs text-ink-3">
                                            <th scope="col" class="py-1 font-medium">{{ __('inflation.chart.month') }}</th>
                                            <th scope="col" class="py-1 text-right font-medium">{{ __('inflation.chart.personal') }}</th>
                                            <th scope="col" class="py-1 text-right font-medium">{{ __('inflation.chart.official') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-rule">
                                        @foreach ($p['series'] as $s)
                                            <tr>
                                                <th scope="row" class="py-1 text-left font-normal text-ink-2">{{ $month($s['period'], 'F Y') }}</th>
                                                <td class="py-1 text-right text-ink">{{ $pct($s['personal'], 2) }}</td>
                                                <td class="py-1 text-right text-ink-2">{{ $pct($s['official'], 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </details>
                        </div>
                    </x-ui.sheet>

                    <section id="sepet" aria-labelledby="sepet-baslik" class="scroll-mt-20">
                        <h2 id="sepet-baslik" class="font-serif text-xl font-semibold text-ink">{{ __('inflation.basket.title') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ __('inflation.basket.note') }}</p>
                        <div class="mt-4 space-y-3">
                            @foreach ($p['groups'] as $g)
                                <details class="rounded-[4px] border border-rule bg-sheet">
                                    <summary class="figures flex cursor-pointer flex-wrap items-baseline gap-x-4 gap-y-1 px-4 py-3 text-sm">
                                        <span class="min-w-0 flex-1 font-medium text-ink">{{ __('inflation.groups.'.$g['group']) }}</span>
                                        <span class="text-xs text-ink-3">{{ __('inflation.basket.weight') }} {{ $pct($g['weight'] * 100) }}</span>
                                        <span class="text-xs text-ink-3">{{ __('inflation.basket.change') }} {{ $pct($g['change']) }}</span>
                                        <span class="w-24 text-right text-xs font-medium text-ink">{{ __('inflation.basket.points', ['value' => $points($g['contribution'])]) }}</span>
                                    </summary>
                                    <ul class="divide-y divide-rule border-t border-rule">
                                        @foreach ($g['categories'] as $c)
                                            <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2 text-sm">
                                                <span class="min-w-0 flex-1 truncate text-ink">{{ $c['name'] ?? __('inflation.basket.uncategorized') }}</span>
                                                <span class="figures text-xs text-ink-2">{{ $money($c['spend_minor']) }}</span>
                                                @if ($c['id'] !== null)
                                                    <form method="POST" action="{{ route('inflation.categories.update', $c['id']) }}" class="flex items-center gap-1.5" x-data="submitOnChange">
                                                        @csrf
                                                        @method('PUT')
                                                        <label class="sr-only" for="grup-{{ $c['id'] }}">{{ __('inflation.basket.groupFor', ['category' => $c['name']]) }}</label>
                                                        <select id="grup-{{ $c['id'] }}" name="cpi_group" x-on:change="submit" class="max-w-52 rounded-[3px] border border-rule-strong bg-sheet px-2 py-1 text-xs text-ink">
                                                            <option value="" @selected(! $c['chosen'])>{{ __('inflation.basket.guessed') }}</option>
                                                            @foreach ($groups as $key)
                                                                <option value="{{ $key }}" @selected($c['chosen'] && $key === $g['group'])>{{ __('inflation.groups.'.$key) }}</option>
                                                            @endforeach
                                                        </select>
                                                        <noscript><x-ui.button type="submit" variant="quiet">{{ __('web.inflation.save') }}</x-ui.button></noscript>
                                                    </form>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endforeach
                        </div>
                    </section>
                </div>

                <aside class="space-y-8 text-sm">
                    <section aria-labelledby="alim-baslik">
                        <h2 id="alim-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('inflation.purchasing.title') }}</h2>
                        <p class="mt-3 text-ink-2">{{ __('inflation.purchasing.value', ['value' => number_format($p['purchasing']['value_of_1000'], 0, ',', '.')]) }}</p>
                        @if ($ic = $p['purchasing']['income_change'])
                            <p class="mt-3 font-medium text-ink">{{ __('inflation.purchasing.income') }}</p>
                            <p class="text-ink-2">{{ __('inflation.purchasing.incomeNominal', ['value' => number_format($ic['nominal'], 1, ',', '.')]) }}</p>
                            <p class="text-ink-2">{{ __('inflation.purchasing.incomeReal', ['value' => number_format($ic['real'], 1, ',', '.')]) }}</p>
                            <p class="mt-1 text-xs text-ink-3">{{ __('inflation.purchasing.incomeHint') }}</p>
                        @else
                            <p class="mt-3 text-xs text-ink-3">{{ __('inflation.purchasing.incomeMissing') }}</p>
                        @endif
                    </section>

                    @if ($threshold)
                        <section aria-labelledby="esik-baslik" @class(['rounded-[4px] border p-4', 'border-income/50' => $threshold['gap'] >= 0, 'border-danger bg-danger-wash' => $threshold['gap'] < 0])>
                            <h2 id="esik-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('web.inflation.threshold') }}</h2>
                            <p class="figures mt-2 text-ink-2">{{ __('web.inflation.thresholdNote', ['base' => $money($threshold['base']), 'needed' => $money($threshold['needed'])]) }}</p>
                            <p class="figures mt-2 text-ink">{{ __($threshold['gap'] >= 0 ? 'web.inflation.thresholdAbove' : 'web.inflation.thresholdBelow', ['current' => $money($threshold['current']), 'gap' => $money(abs($threshold['gap']))]) }}</p>
                        </section>
                    @endif
                </aside>
            </div>
        @endif

        @isset($p['plans'])
            <div class="mt-10 grid grid-cols-1 gap-8 xl:grid-cols-2">
                <x-ui.sheet :title="__('inflation.goals.title')">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('inflation.goals.note', ['rate' => number_format($p['plans']['expected_annual'], 1, ',', '.')]) }}</p>
                    @if ($p['plans']['goals'] === [])
                        <p class="p-4 text-sm text-ink-3">{{ __('inflation.goals.empty') }}</p>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($p['plans']['goals'] as $goal)
                                <li class="figures grid grid-cols-[1fr_auto] gap-x-4 gap-y-0.5 px-4 py-3 text-sm">
                                    <a href="{{ route('goals.show', $goal['id']) }}" class="font-medium text-ink hover:text-accent">{{ $goal['title'] }}</a>
                                    <span class="text-right text-xs text-ink-3">{{ trans_choice('inflation.goals.left', $goal['months_left'], ['months' => $goal['months_left']]) }}</span>
                                    <span class="text-ink-2">{{ __('inflation.goals.target') }}: {{ $money($goal['target_minor']) }}</span>
                                    <span class="text-right text-ink">{{ __('inflation.goals.inflated') }}: {{ $money($goal['inflated_target_minor']) }}</span>
                                    <span class="text-ink-2">{{ __('inflation.goals.monthly') }}: {{ __('web.inflation.perMonth', ['amount' => $money($goal['monthly_inflated_minor'])]) }}</span>
                                    <span class="text-right text-xs text-ink-3">{{ __('inflation.goals.monthlyPlain', ['amount' => $money($goal['monthly_minor'])]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.sheet>

                <x-ui.sheet :title="__('inflation.budgets.title')" id="butce">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('inflation.budgets.note') }}</p>
                    @error('budget')<p class="mx-4 mt-2 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    @if ($p['plans']['budgets'] === [])
                        <p class="p-4 text-sm text-ink-3">{{ __('inflation.budgets.empty') }}</p>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($p['plans']['budgets'] as $b)
                                <li class="figures flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm">
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium text-ink">{{ $b['category'] }}</span>
                                        <span class="block text-xs text-ink-3">{{ __('inflation.groups.'.$b['group']) }} · {{ __('inflation.budgets.rate', ['value' => number_format($b['monthly_rate'], 2, ',', '.')]) }}</span>
                                    </span>
                                    <span class="text-ink-2">{{ $money($b['limit_minor']) }} → <span class="font-medium text-ink">{{ $money($b['suggested_minor']) }}</span></span>
                                    <form method="POST" action="{{ route('inflation.budgets.apply', $b['category_id']) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="quiet">{{ __('inflation.budgets.apply') }}</x-ui.button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.sheet>
            </div>
        @endisset
    @endif
</x-layouts.app>

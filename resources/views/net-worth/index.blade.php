{{--
    Net varlık (ADR 0036): bugünkü değer, aylık geçmiş grafiği ve tablosu,
    değişimin nedenleri, varlık ve borç listesi, yeni kalem formu. Gizlilik
    modunda grafik çizilmez, tutarlar gizlenir.
--}}
@use('App\Domain\Money\Currency')
@use('App\Http\Controllers\Web\NetWorthController')
@use('App\Http\Requests\Web\SaveNetWorthValueForm')
@use('App\Services\NetWorth\ItemKind')
@use('App\Services\NetWorth\NetWorthTimeline')
@use('App\Services\Stocks\StockPortfolio')
@use('App\View\MoneyFormatter')
@use('App\View\NetWorthChart')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m, ?string $cur = null) => MoneyFormatter::format($m, $cur ?? $currency, $locale, $masked);
    $signed = fn (int $m) => ($m > 0 ? '+' : '').$money($m);
    $date = fn ($d, string $fmt = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $now = $h['points'][array_key_last($h['points'])];
    $month = $h['changes'] === [] ? null : $h['changes'][array_key_last($h['changes'])];
    $monthTotal = $month === null ? 0 : array_sum($month);
    $trend = ['down', 'same', 'up'][($monthTotal <=> 0) + 1];
    // Tek ayda "bu ay" ile bütün dönem aynıdır; ikinci sütun yazılmaz.
    $showPeriod = count($h['changes']) > 1;
    $period = [];
    foreach (NetWorthTimeline::REASONS as $reason) {
        $period[$reason] = array_sum(array_column($h['changes'], $reason));
    }
    $repaidMonth = $h['repaid'] === [] ? 0 : $h['repaid'][array_key_last($h['repaid'])];
    $repaidPeriod = array_sum($h['repaid']);
    $kinds = ['assets' => [], 'debts' => []];
    foreach (ItemKind::cases() as $k) {
        $kinds[$k->isDebt() ? 'debts' : 'assets'][] = $k;
    }
    $staleBefore = $today->subMonthsNoOverflow(3)->toDateString();
@endphp
<x-layouts.app :title="__('networth.title')">
    <x-ui.page-header :title="__('networth.title')" :note="__('networth.note')" />

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($h['missing'] !== [])
                <x-ui.alert tone="info">{{ __('networth.missing', ['currencies' => implode(', ', $h['missing'])]) }}</x-ui.alert>
            @elseif ($stale)
                <x-ui.alert tone="info">{{ __('networth.stale') }}</x-ui.alert>
            @endif

            <section aria-labelledby="net-baslik">
                <h2 id="net-baslik" class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('networth.result.net') }}</h2>
                <p @class(['figures mt-1 font-serif text-4xl font-semibold tracking-[-0.01em] break-words sm:text-5xl', 'text-danger' => $now['net'] < 0, 'text-ink' => $now['net'] >= 0])>{{ $money($now['net']) }}</p>
                <p class="figures mt-1 text-sm text-ink-2">{{ __('networth.result.today', ['currency' => $currency]) }}. {{ $month === null ? __('networth.result.first') : __('networth.result.'.$trend, ['amount' => $money(abs($monthTotal))]) }}</p>
                <dl class="figures mt-4 grid grid-cols-1 gap-x-8 gap-y-2 border-t border-rule pt-3 sm:max-w-lg sm:grid-cols-2">
                    @foreach (['assets' => 'bg-chart-in', 'debts' => 'bg-chart-out'] as $side => $swatch)
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="flex items-center gap-2 text-sm text-ink-2"><span class="size-2.5 rounded-[2px] {{ $swatch }}" aria-hidden="true"></span>{{ __('networth.result.'.$side) }}</dt>
                            <dd class="font-semibold text-ink">{{ $money($now[$side]) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section aria-labelledby="gecmis-baslik">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h2 id="gecmis-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('networth.chart.title') }}</h2>
                    <nav aria-label="{{ __('networth.range.label') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5">
                        @foreach (NetWorthController::RANGES as $r)
                            <a href="{{ route('net-worth.index', ['ay' => $r]) }}" @if ($r === $months) aria-current="page" @endif
                                @class(['rounded-[3px] px-3 py-1.5 text-sm', 'bg-ink text-paper' => $r === $months, 'text-ink-2 hover:text-ink' => $r !== $months])>{{ __('networth.range.months', ['count' => $r]) }}</a>
                        @endforeach
                    </nav>
                </div>
                <div class="mt-3 rounded-[4px] border border-rule bg-sheet p-4">
                    @unless ($masked)
                        @php
                            $series = [
                                ['label' => __('networth.result.net'), 'key' => 'h-0.5 w-4 rounded-full bg-ink', 'dot' => 'bg-ink'],
                                ['label' => __('networth.result.assets'), 'key' => 'size-2.5 rounded-[2px] bg-chart-in'],
                                ['label' => __('networth.result.debts'), 'key' => 'size-2.5 rounded-[2px] bg-chart-out'],
                            ];
                            $items = array_map(fn (array $point, string $day) => [
                                'label' => $date($day, count($h['dates']) > 14 ? 'M y' : 'M'), 'title' => $date($day, 'j M Y'),
                                'bars' => [[[$point['assets'], 'bg-chart-in'], [-$point['debts'], 'bg-chart-out']]],
                                'values' => [$money($point['net']), $money($point['assets']), $money($point['debts'])],
                                'dots' => [$chart['scale']->y($point['net'])],
                            ], $h['points'], $h['dates']);
                        @endphp
                        <x-chart.legend :$series />
                        <x-chart.columns class="mt-3" height="h-60" :scale="$chart['scale']" :label="__('networth.chart.title')" :$series :$items :tick="fn (int $v) => MoneyFormatter::compact($v, $currency, $locale)">
                            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" class="draw-line absolute inset-0 size-full overflow-visible" aria-hidden="true" focusable="false">
                                <polyline points="{{ $chart['net'] }}" fill="none" class="stroke-sheet" stroke-width="5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                                <polyline points="{{ $chart['net'] }}" fill="none" class="stroke-ink" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                            </svg>
                        </x-chart.columns>
                    @endunless
                    <details @class(['mt-3' => ! $masked])>
                        <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('networth.chart.table') }}</summary>
                        <div class="overflow-x-auto">
                            <table class="figures mt-2 w-full text-xs sm:text-sm">
                                <caption class="sr-only">{{ __('networth.chart.caption') }}</caption>
                                <thead>
                                    <tr class="text-left text-xs text-ink-3">
                                        <th scope="col" class="py-1 font-medium">{{ __('networth.chart.date') }}</th>
                                        <th scope="col" class="hidden py-1 pl-2 text-right font-medium sm:table-cell">{{ __('networth.result.assets') }}</th>
                                        <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('networth.result.debts') }}</th>
                                        <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('networth.result.net') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rule">
                                    @foreach (array_reverse($h['points'], true) as $i => $p)
                                        <tr>
                                            <th scope="row" class="py-1 text-left font-normal whitespace-nowrap text-ink-2">{{ $date($h['dates'][$i], 'j M y') }}</th>
                                            <td class="hidden py-1 pl-2 text-right text-ink-2 sm:table-cell">{{ $money($p['assets']) }}</td>
                                            <td class="py-1 pl-2 text-right text-ink-2">{{ $money($p['debts']) }}</td>
                                            <td @class(['py-1 pl-2 text-right font-medium', 'text-danger' => $p['net'] < 0, 'text-ink' => $p['net'] >= 0])>{{ $money($p['net']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>
                @unless ($h['exact'])
                    <p class="mt-2 text-xs text-ink-3">{{ __('networth.approx') }}</p>
                @endunless
            </section>

            @if ($month !== null)
                <x-ui.sheet :title="__('networth.changes.title')" id="degisim">
                    <div class="overflow-x-auto px-4 pb-3">
                        <table class="figures w-full text-xs sm:text-sm">
                            <thead>
                                <tr class="text-left align-bottom text-xs text-ink-3">
                                    <th scope="col" class="py-2 font-medium">{{ __('networth.changes.reason') }}</th>
                                    <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('networth.changes.month') }}</th>
                                    @if ($showPeriod)
                                        <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('networth.changes.period', ['date' => $date($h['dates'][0], 'j M y')]) }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-rule border-y border-rule">
                                @foreach (NetWorthTimeline::REASONS as $reason)
                                    @continue ($month[$reason] === 0 && $period[$reason] === 0)
                                    <tr>
                                        <th scope="row" class="py-2 text-left font-normal text-ink-2">{{ __('networth.changes.reasons.'.$reason) }}</th>
                                        <td class="py-2 pl-2 text-right whitespace-nowrap text-ink">{{ $signed($month[$reason]) }}</td>
                                        @if ($showPeriod)
                                            <td class="py-2 pl-2 text-right whitespace-nowrap text-ink">{{ $signed($period[$reason]) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="font-semibold text-ink">
                                    <th scope="row" class="pt-2 text-left">{{ __('networth.changes.total') }}</th>
                                    <td class="pt-2 pl-2 text-right whitespace-nowrap">{{ $signed($monthTotal) }}</td>
                                    @if ($showPeriod)
                                        <td class="pt-2 pl-2 text-right whitespace-nowrap">{{ $signed(array_sum($period)) }}</td>
                                    @endif
                                </tr>
                            </tfoot>
                        </table>
                        @if ($repaidPeriod > 0)
                            {{-- Toplamın dışında: tabloya satır olarak konmaz (ADR 0075). --}}
                            <dl class="figures mt-4 rounded-[3px] bg-paper-2 px-3 py-2.5 text-xs sm:text-sm">
                                <div class="flex items-baseline justify-between gap-3"><dt class="text-ink-2">{{ __('networth.repaid.month') }}</dt><dd class="whitespace-nowrap text-ink">{{ $money($repaidMonth) }}</dd></div>
                                @if ($showPeriod)
                                    <div class="mt-1 flex items-baseline justify-between gap-3"><dt class="text-ink-2">{{ __('networth.repaid.period', ['date' => $date($h['dates'][0], 'j M y')]) }}</dt><dd class="whitespace-nowrap text-ink">{{ $money($repaidPeriod) }}</dd></div>
                                @endif
                            </dl>
                            <p class="mt-2 text-xs text-ink-3">{{ __('networth.repaid.note') }}</p>
                        @endif
                    </div>
                </x-ui.sheet>
            @endif

            @foreach ($groups as $side => $rows)
                <x-ui.sheet :title="__('networth.result.'.$side)" :id="'kalem-'.$side">
                    <x-slot:aside><span class="figures text-sm font-semibold text-ink">{{ $money($now[$side]) }}</span></x-slot:aside>
                    @if ($rows === [])
                        <p class="p-4 text-sm text-ink-2">{{ __('networth.list.'.($side === 'assets' ? 'noAssets' : 'noDebts')) }}</p>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($rows as ['position' => $p, 'value' => $value])
                                @php
                                    $name = match ($p->source) {
                                        'installments' => __('networth.list.installments', ['name' => $p->name ?: __('networth.list.installmentsUnnamed')]),
                                        'portfolio' => __('rates.symbols.'.$p->name),
                                        'people' => __('networth.list.people.'.$p->type),
                                        default => $p->name,
                                    };
                                    $href = match (true) {
                                        $p->source === 'item' => route('net-worth.show', $p->id),
                                        $p->source === 'portfolio' => route('portfolio.index'),
                                        $p->source === 'stock' => route('stocks.show', $p->id),
                                        $p->source === 'loan' => route('loans.show', $p->id),
                                        $p->source === 'people' => route('debts.index'),
                                        $p->source === 'installments' || $p->type === 'credit_card' => url('/cards'),
                                        default => url('/accounts'),
                                    };
                                    $isOld = $p->valuedOn !== null && ($p->source === 'stock' ? StockPortfolio::isOld($p->valuedOn, $today) : $p->valuedOn < $staleBefore);
                                    $details = array_filter([__('networth.types.'.$p->type), $p->valuedOn ? __('networth.list.valuedOn', ['date' => $date($p->valuedOn, 'j M Y')]) : null]);
                                @endphp
                                <li class="flex items-baseline justify-between gap-3 px-4 py-2.5">
                                    <div class="min-w-0">
                                        <a href="{{ $href }}" class="font-medium break-words text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ $name }}</a>
                                        <p class="text-xs text-ink-3">
                                            {{ implode(' · ', $details) }}
                                            @if ($isOld)
                                                <x-ui.tag tone="accent" class="ml-1" :title="__($p->source === 'stock' ? 'networth.list.staleStock' : 'networth.list.staleHint')">{{ __('networth.list.stale') }}</x-ui.tag>
                                            @endif
                                        </p>
                                    </div>
                                    <p class="figures shrink-0 text-right text-ink">
                                        {{ $value === null ? __('networth.list.noRate') : $money($value) }}
                                        @if ($p->currency !== $currency)
                                            <span class="block text-xs text-ink-3">{{ $money(abs((int) $p->current()), $p->currency) }}</span>
                                        @endif
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.sheet>
            @endforeach

            @if ($closed->isNotEmpty())
                <details class="text-sm">
                    <summary class="cursor-pointer text-ink-2 hover:text-ink">{{ __('networth.list.closed') }} ({{ $closed->count() }})</summary>
                    <ul class="mt-2 divide-y divide-rule border-y border-rule">
                        @foreach ($closed as $item)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2">
                                <a href="{{ route('net-worth.show', $item->id) }}" class="min-w-0 break-words text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ $item->name }}</a>
                                <span class="text-xs text-ink-3">{{ __('networth.list.closedOn', ['date' => $date($item->closed_on)]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        <aside class="space-y-8">
            <form method="POST" action="{{ route('net-worth.store') }}" class="space-y-4" aria-labelledby="ekle-baslik">
                @csrf
                <x-form-once />
                <h2 id="ekle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('networth.form.title') }}</h2>
                <x-ui.field name="name" :label="__('networth.form.name')" maxlength="80" required autocomplete="off" :placeholder="__('networth.form.namePlaceholder')" />
                <x-ui.select name="kind" :label="__('networth.form.kind')">
                    @foreach ($kinds as $side => $options)
                        <optgroup label="{{ __('networth.form.'.$side) }}">
                            @foreach ($options as $k)
                                <option value="{{ $k->value }}" @selected(old('kind') === $k->value)>{{ __('networth.types.'.$k->value) }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="amount" :label="__('networth.form.amount')" inputmode="decimal" autocomplete="off" required :hint="__('networth.form.amountHint')" />
                <x-ui.select name="currency" :label="__('networth.form.currency')">
                    @foreach (Currency::cases() as $c)
                        <option value="{{ $c->value }}" @selected(old('currency', $currency) === $c->value)>{{ $c->value }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="valued_on" type="date" :label="__('networth.form.valuedOn')" :value="$today->toDateString()" required :min="SaveNetWorthValueForm::EARLIEST" :max="$today->toDateString()" />
                <x-ui.button>{{ __('networth.form.submit') }}</x-ui.button>
            </form>

            <section aria-labelledby="yontem-baslik" class="text-sm">
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('networth.method.title') }}</h2>
                @foreach (['history', 'installments', 'loans', 'rates'] as $note)
                    <p class="mt-2 text-ink-2">{{ __('networth.method.'.$note) }}</p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

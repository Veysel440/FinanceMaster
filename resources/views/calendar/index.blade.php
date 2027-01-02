{{--
    Takvim: ay ızgarası (Pazartesi ilk; en yoğun ödeme haftası işaretli), ay
    özeti ve seçilen günün ayrıntısı. Gün seçimi bağlantıyla; JavaScript yok.
--}}
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m, string $c) => MoneyFormatter::format($m, $c, $locale, $masked);
    $monthName = $month->locale($locale)->translatedFormat('F Y');
    $prev = $month->subMonth()->format('Y-m');
    $next = $month->addMonth()->format('Y-m');
    $monday = $month->startOfWeek(\Carbon\CarbonInterface::MONDAY);
    $kindColor = ['recurring' => 'bg-accent', 'installment' => 'bg-ink-2', 'loan' => 'bg-danger', 'debt' => 'bg-danger', 'receivable' => 'bg-income', 'card_due' => 'bg-danger', 'goal_deadline' => 'bg-income', 'cancel_by' => 'bg-danger', 'rent_renewal' => 'bg-accent', 'return_by' => 'bg-danger', 'warranty_end' => 'bg-ink-2', 'vehicle_tax' => 'bg-danger', 'inspection_end' => 'bg-accent', 'exhaust_end' => 'bg-accent', 'insurance_end' => 'bg-accent', 'casco_end' => 'bg-accent', 'rent_tax_filing' => 'bg-danger', 'rent_tax_second' => 'bg-danger', 'zakat_due' => 'bg-accent', 'stock_ipo' => 'bg-accent', 'stock_dividend' => 'bg-income', 'stock_report' => 'bg-ink-2', 'circle' => 'bg-danger', 'circle_turn' => 'bg-income', 'deposit' => 'bg-income'];
    $kindLabel = ['recurring' => __('calendar.day.recurring'), 'installment' => __('calendar.day.installment'), 'loan' => __('calendar.day.loan'), 'debt' => __('calendar.day.debt'), 'receivable' => __('calendar.day.receivable'), 'card_due' => __('calendar.day.cardDue'), 'goal_deadline' => __('calendar.day.goalDeadline'), 'cancel_by' => __('calendar.day.cancelBy'), 'rent_renewal' => __('calendar.day.rentRenewal'), 'return_by' => __('calendar.day.returnBy'), 'warranty_end' => __('calendar.day.warrantyEnd'), 'vehicle_tax' => __('calendar.day.vehicleTax'), 'inspection_end' => __('calendar.day.inspectionEnd'), 'exhaust_end' => __('calendar.day.exhaustEnd'), 'insurance_end' => __('calendar.day.insuranceEnd'), 'casco_end' => __('calendar.day.cascoEnd'), 'rent_tax_filing' => __('calendar.day.rentTaxFiling'), 'rent_tax_second' => __('calendar.day.rentTaxSecond'), 'zakat_due' => __('calendar.day.zakatDue'), 'stock_ipo' => __('calendar.day.stockIpo'), 'stock_dividend' => __('calendar.day.stockDividend'), 'stock_report' => __('calendar.day.stockReport'), 'circle' => __('calendar.day.circle'), 'circle_turn' => __('calendar.day.circleTurn'), 'deposit' => __('calendar.day.deposit')];
    $selectedCell = null;
    foreach ($grid['weeks'] as $week) {
        foreach ($week as $cell) {
            if ($cell && $cell['date']->toDateString() === $selected) {
                $selectedCell = $cell;
            }
        }
    }
    $busiest = $grid['busiestWeek'];
@endphp
<x-layouts.app :title="__('calendar.title')">
    <x-ui.page-header :title="__('calendar.title')" :note="__('calendar.note')" />

    <nav aria-label="{{ $monthName }}" class="mb-6 flex flex-wrap items-center gap-3">
        <a href="{{ route('calendar.index', ['ay' => $prev]) }}" class="rounded-[3px] p-1.5 text-ink-2 hover:bg-paper-2 hover:text-ink" title="{{ __('calendar.nav.previous') }}"><x-icon name="chevron-left" :size="18" /><span class="sr-only">{{ __('calendar.nav.previous') }}</span></a>
        <h2 class="font-serif text-2xl font-semibold text-ink">{{ $monthName }}</h2>
        <a href="{{ route('calendar.index', ['ay' => $next]) }}" class="rounded-[3px] p-1.5 text-ink-2 hover:bg-paper-2 hover:text-ink" title="{{ __('calendar.nav.next') }}"><x-icon name="chevron-right" :size="18" /><span class="sr-only">{{ __('calendar.nav.next') }}</span></a>
        @if ($month->format('Y-m') !== $today->format('Y-m'))
            <a href="{{ route('calendar.index') }}" class="text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('calendar.nav.today') }}</a>
        @endif
    </nav>

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div>
            <table class="w-full table-fixed border-collapse text-sm" aria-label="{{ __('calendar.grid.label', ['month' => $monthName]) }}">
                <thead>
                    <tr>
                        @for ($i = 0; $i < 7; $i++)
                            <th scope="col" class="pb-2 text-left text-xs font-medium text-ink-3">{{ $monday->addDays($i)->locale($locale)->translatedFormat('D') }}</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grid['weeks'] as $w => $week)
                        <tr @class(['outline outline-2 -outline-offset-1 outline-accent/60' => $busiest === $w])>
                            @foreach ($week as $cell)
                                @if ($cell === null)
                                    <td class="h-20 border border-rule bg-paper-2/40 sm:h-24"></td>
                                @else
                                    @php
                                        $key = $cell['date']->toDateString();
                                        $mine = $cell['actual'][$mainCurrency] ?? null;
                                        $details = [];
                                        foreach ($cell['actual'] as $c => $a) {
                                            if ($a['income'] > 0) { $details[] = __('calendar.grid.income', ['amount' => $money($a['income'], $c)]); }
                                            if ($a['expense'] !== 0) { $details[] = __($a['expense'] > 0 ? 'calendar.grid.expense' : 'calendar.grid.refund', ['amount' => $money(abs($a['expense']), $c)]); }
                                        }
                                        if ($cell['events'] !== []) { $details[] = trans_choice('calendar.grid.events', count($cell['events']), ['count' => count($cell['events'])]); }
                                        $dayLabel = __('calendar.grid.dayLabel', ['date' => $cell['date']->locale($locale)->translatedFormat('j F l'), 'details' => $details === [] ? __('calendar.grid.nothing') : implode(', ', $details)]);
                                    @endphp
                                    <td @class(['h-20 border border-rule p-0 align-top sm:h-24', 'bg-accent/10' => $key === $selected, 'bg-sheet' => $key !== $selected])>
                                        <a href="{{ route('calendar.index', ['ay' => $month->format('Y-m'), 'gun' => $key]) }}#gun" aria-label="{{ $dayLabel }}"
                                            @if ($key === $selected) aria-current="date" @endif
                                            class="flex h-full flex-col gap-0.5 p-1.5 sm:pr-0 hover:bg-paper-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent">
                                            <span @class(['figures text-xs', 'inline-flex size-5 items-center justify-center rounded-full bg-accent font-semibold text-accent-ink' => $cell['isToday'], 'text-ink-3' => $cell['isPast'] && ! $cell['isToday'], 'text-ink' => ! $cell['isPast'] && ! $cell['isToday']])>{{ $cell['date']->day }}</span>
                                            @if ($mine && ! $masked)
                                                @if ($mine['income'] > 0)<span class="figures hidden truncate text-[0.7rem] tracking-tight text-income sm:block">+{{ $money($mine['income'], $mainCurrency) }}</span>@endif
                                                @if ($mine['expense'] !== 0)<span class="figures hidden truncate text-[0.7rem] tracking-tight text-ink-2 sm:block">{{ $mine['expense'] > 0 ? '−' : '+' }}{{ $money(abs($mine['expense']), $mainCurrency) }}</span>@endif
                                            @endif
                                            @if ($cell['events'] !== [])
                                                <span class="mt-auto flex flex-wrap gap-0.5" aria-hidden="true">
                                                    @foreach (array_slice($cell['events'], 0, 4) as $e)
                                                        <span @class(['h-1.5 w-3 rounded-full', $kindColor[$e['kind']] ?? 'bg-ink-3'])></span>
                                                    @endforeach
                                                </span>
                                            @endif
                                        </a>
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-2" aria-label="{{ __('calendar.legend.planned') }}">
                {{-- Yalnızca bu ayda görünen türler. --}}
                @foreach (array_intersect_key($kindLabel, collect($grid['weeks'])->collapse()->pluck('events')->collapse()->keyBy('kind')->all()) as $kind => $label)
                    <li class="flex items-center gap-1.5"><span class="h-1.5 w-3 rounded-full {{ $kindColor[$kind] }}" aria-hidden="true"></span>{{ $label }}</li>
                @endforeach
                @if ($busiest !== null)
                    <li class="flex items-center gap-1.5"><span class="h-3 w-4 rounded-[2px] outline outline-2 outline-accent/60" aria-hidden="true"></span>{{ __('web.calendar.busiest') }}</li>
                @endif
            </ul>
        </div>

        <aside class="side-column space-y-8">
            <section aria-labelledby="ozet-baslik">
                <h2 id="ozet-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('calendar.summary.label', ['month' => $monthName]) }}</h2>
                @forelse ($grid['summary'] as $cur => $s)
                    <dl class="figures mt-3 grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                        @if (count($grid['summary']) > 1)<dt class="col-span-2 text-xs font-medium text-ink-3">{{ $cur }}</dt>@endif
                        <dt class="text-ink-2">{{ __('calendar.summary.income') }}</dt><dd class="text-right text-income">{{ $money($s['income'], $cur) }}</dd>
                        <dt class="text-ink-2">{{ __('calendar.summary.expense') }}</dt><dd class="text-right text-ink">{{ $money($s['expense'], $cur) }}</dd>
                        <dt class="text-ink-2">{{ __('calendar.summary.plannedIncome') }}</dt><dd class="text-right text-ink-2">{{ $money($s['plannedIncome'], $cur) }}</dd>
                        <dt class="text-ink-2">{{ __('calendar.summary.plannedExpense') }}</dt><dd class="text-right text-ink-2">{{ $money($s['plannedExpense'], $cur) }}</dd>
                    </dl>
                @empty
                    <p class="mt-3 text-sm text-ink-3">{{ __('calendar.grid.nothing') }}</p>
                @endforelse
                @if ($busiest !== null)
                    <p class="mt-3 text-xs text-ink-2">{{ __('web.calendar.busiestNote', ['amount' => $money($grid['weekLoads'][$busiest], $mainCurrency)]) }}</p>
                @endif
            </section>

            @if ($selectedCell)
                <section id="gun" aria-labelledby="gun-baslik" class="scroll-mt-20">
                    <h2 id="gun-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $selectedCell['date']->locale($locale)->translatedFormat('j F, l') }}</h2>
                    @if ($selectedCell['actual'] === [] && $selectedCell['events'] === [])
                        <p class="mt-3 text-sm text-ink-3">{{ __('calendar.day.empty') }}</p>
                    @endif
                    @if ($selectedCell['actual'] !== [])
                        <p class="mt-3 text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('calendar.day.actual') }}</p>
                        <dl class="figures mt-1 grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                            @foreach ($selectedCell['actual'] as $cur => $a)
                                @if ($a['income'] > 0)<dt class="text-ink-2">{{ __('calendar.day.income') }}</dt><dd class="text-right text-income">+{{ $money($a['income'], $cur) }}</dd>@endif
                                @if ($a['expense'] !== 0)<dt class="text-ink-2">{{ __($a['expense'] > 0 ? 'calendar.day.expense' : 'calendar.day.refund') }}</dt><dd class="text-right text-ink">{{ $a['expense'] > 0 ? '−' : '+' }}{{ $money(abs($a['expense']), $cur) }}</dd>@endif
                            @endforeach
                        </dl>
                        <a href="{{ route('transactions.index', ['from' => $selected, 'to' => $selected]) }}" class="mt-1 inline-block text-xs text-accent underline underline-offset-2">{{ __('common.nav.transactions') }}</a>
                    @endif
                    @if ($selectedCell['events'] !== [])
                        <p class="mt-4 text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('calendar.day.planned') }}</p>
                        <ul class="mt-1 divide-y divide-rule text-sm">
                            @foreach ($selectedCell['events'] as $e)
                                @php
                                    $href = match ($e['kind']) {
                                        'recurring' => route('recurring.index'),
                                        'installment', 'card_due' => route('cards.index'),
                                        'loan' => route('loans.show', $e['ref_id']),
                                        'debt', 'receivable' => route('debts.show', $e['ref_id']),
                                        'goal_deadline' => route('goals.show', $e['ref_id']),
                                        'cancel_by' => route('subscriptions.index'),
                                        'rent_renewal' => route('rent.index').'#kira-'.$e['ref_id'],
                                        'return_by', 'warranty_end' => route('warranties.index'),
                                        'vehicle_tax', 'inspection_end', 'exhaust_end', 'insurance_end', 'casco_end' => route('vehicles.index').'#arac-'.$e['ref_id'],
                                        'rent_tax_filing', 'rent_tax_second' => route('rent-tax.index', ['yil' => $e['ref_id']]),
                                        'zakat_due' => route('zakat.index'),
                                        'stock_ipo', 'stock_dividend', 'stock_report' => route('stocks.days'),
                                        'circle', 'circle_turn' => route('circles.index').'#gun-'.$e['ref_id'],
                                        'deposit' => route('deposits.index').'#vade-'.$e['ref_id'],
                                        default => null,
                                    };
                                @endphp
                                <li class="flex items-baseline gap-2 py-2">
                                    <span class="h-1.5 w-3 shrink-0 rounded-full {{ $kindColor[$e['kind']] ?? 'bg-ink-3' }}" aria-hidden="true"></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-xs text-ink-3">{{ $kindLabel[$e['kind']] ?? '' }}</span>
                                        @if ($href)<a href="{{ $href }}" class="truncate text-ink hover:text-accent">{{ DebtText::planned($e['kind'], $e['title']) }}</a>@else<span class="truncate text-ink">{{ $e['title'] }}</span>@endif
                                    </span>
                                    @if ($e['amount_minor'] !== null)
                                        @if ($e['kind'] === 'goal_deadline')
                                            <span class="figures text-xs text-ink-2">{{ $e['amount_minor'] > 0 ? __('calendar.day.remaining', ['amount' => $money($e['amount_minor'], $e['currency'])]) : __('calendar.day.goalDone') }}</span>
                                        @elseif ($e['kind'] === 'card_due' && ! $e['planned'] && $e['remaining_minor'] === 0 && $e['amount_minor'] > 0)
                                            <span class="text-xs text-ink-2">{{ __('calendar.day.cardPaid') }}</span>
                                        @else
                                            <x-ui.amount :minor="$e['remaining_minor'] ?? $e['amount_minor']" :currency="$e['currency']" :kind="in_array($e['kind'], ['receivable', 'circle_turn', 'deposit'], true) ? null : $e['type']" class="text-sm" />
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</x-layouts.app>

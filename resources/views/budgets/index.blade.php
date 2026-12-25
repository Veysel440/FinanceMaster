{{--
    Bütçeler, dönem dönem (takvim ayı ya da maaş gününden maaş gününe, ADR 0039).
    Her satır: harcama / sınır, durum etiketi, geçen süreyi gösteren kesik çizgili
    çubuk, hız tahmini ve günlük pay. Formlar JavaScript olmadan çalışır.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@use('App\View\RichText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $minor, string $code) => MoneyFormatter::format(abs($minor), $code, $locale, $masked);
    $salary = ! $periods->isCalendar();
    $key = $month->format('Y-m');
    $monthName = $month->locale($locale)->translatedFormat('F');
    $short = fn ($date) => $date->locale($locale)->translatedFormat('j M');
    $range = $short($period->start).' – '.$short($period->end);
    $dayName = fn (int $day) => match ($day) {
        1 => __('budgets.period.first'),
        31 => __('budgets.period.last'),
        default => __('budgets.period.nth', ['day' => $day]),
    };
    $link = 'text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink';
    $form = $editing;
@endphp
<x-layouts.app :title="__('budgets.header.title')">
    <x-ui.page-header :title="__('budgets.header.title')" :note="__('budgets.header.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div>
            <nav aria-label="{{ __('budgets.form.month') }}" class="flex items-center justify-between gap-3">
                <a href="{{ route('budgets.index', ['ay' => $previous->format('Y-m')]) }}" class="-m-2 inline-flex items-center gap-1 p-2 text-sm text-ink-2 hover:text-ink">
                    <x-icon name="chevron-left" :size="16" /><span class="sr-only sm:not-sr-only">{{ __($salary ? 'budgets.period.previous' : 'web.budgets.previous') }}</span>
                </a>
                <h2 class="font-serif text-xl font-semibold text-ink" aria-live="polite">{{ $month->locale($locale)->translatedFormat('F Y') }}</h2>
                <a href="{{ route('budgets.index', ['ay' => $next->format('Y-m')]) }}" class="-m-2 inline-flex items-center gap-1 p-2 text-sm text-ink-2 hover:text-ink">
                    <span class="sr-only sm:not-sr-only">{{ __($salary ? 'budgets.period.next' : 'web.budgets.next') }}</span><x-icon name="chevron-right" :size="16" />
                </a>
            </nav>
            <p class="mt-1 mb-4 flex flex-wrap items-baseline justify-center gap-x-3 text-center text-sm text-ink-3">
                <span class="figures">{{ $range }}@if ($periods->isMoved($key)) ({{ __('budgets.period.movedTag') }})@endif</span>
                @unless ($isCurrent)
                    <a href="{{ route('budgets.index') }}" class="{{ $link }}">{{ __($salary ? 'budgets.period.current' : 'web.budgets.thisMonth') }}</a>
                @endunless
                <a href="#donem" class="{{ $link }}">{{ __('budgets.period.change') }}</a>
            </p>

            @if ($totals !== null)
                <section aria-label="{{ __('budgets.period.totals') }}" class="mb-4 rounded-[4px] border border-rule bg-sheet px-4 py-3">
                    <dl class="grid grid-cols-1 gap-2 sm:grid-cols-3 sm:gap-4">
                        @foreach (['income', 'expense', 'net'] as $side)
                            <div class="flex items-baseline justify-between gap-3 sm:block">
                                <dt class="text-sm text-ink-2">{{ __('budgets.period.'.$side) }}</dt>
                                <dd @class(['figures font-serif text-xl font-semibold', 'text-danger' => $totals[$side] < 0, 'text-ink' => $totals[$side] >= 0])>@if ($totals[$side] < 0)−@endif{{ $money($totals[$side], $currency) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($isCurrent)
                        <p class="mt-2 text-sm text-ink-2">{{ trans_choice('budgets.period.untilNext', $period->daysUntilNext($today), ['count' => $period->daysUntilNext($today)]) }}</p>
                    @endif
                </section>
            @endif

            @if ($copyable > 0)
                <form method="POST" action="{{ route('budgets.copy') }}" class="mb-4">
                    @csrf
                    <input type="hidden" name="ay" value="{{ $month->format('Y-m') }}">
                    <x-ui.button variant="quiet"><x-icon name="copy" :size="15" />{{ __($salary ? 'budgets.period.copy' : 'web.budgets.copy', ['count' => $copyable]) }}</x-ui.button>
                </form>
            @endif

            @if ($rows->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('budgets.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('budgets.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('budgets.list.ariaLabel') }}" class="divide-y divide-rule rounded-[4px] border border-rule bg-sheet">
                    @foreach ($rows as $row)
                        @php
                            $b = $row['budget'];
                            $p = $row['pace'];
                            $code = $row['currency'];
                            $carry = $row['carry'];
                        @endphp
                        <li @if ($editing?->id === $b->id) aria-current="true" @endif @class(['px-4 py-4', 'bg-paper-2' => $editing?->id === $b->id])>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="min-w-0 flex-1 font-medium break-words text-ink">{{ $row['name'] }}</span>
                                @switch($p['state'])
                                    @case('exceeded')<x-ui.tag tone="bad">{{ __('budgets.list.exceededTag') }}</x-ui.tag>@break
                                    @case('pace')<x-ui.tag tone="accent">{{ __('web.budgets.paceTag') }}</x-ui.tag>@break
                                    @case('near')<x-ui.tag tone="accent">{{ __('budgets.list.nearTag') }}</x-ui.tag>@break
                                @endswitch
                                @if ($p['phase'] === 'past')<x-ui.tag>{{ __($salary ? 'budgets.period.final' : 'web.budgets.final') }}</x-ui.tag>@endif
                                @if ($p['phase'] === 'future')<x-ui.tag>{{ __('web.budgets.planned') }}</x-ui.tag>@endif
                                <span class="flex gap-0.5">
                                    <a href="{{ route('budgets.index', ['ay' => $month->format('Y-m'), 'duzenle' => $b->id]) }}#butce-baslik" title="{{ __('budgets.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('budgets.list.editSr', ['name' => $row['name']]) }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('budgets.destroy', $b->id) }}" x-data="confirmSubmit" data-confirm="{{ __('budgets.toast.deleteConfirm') }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('budgets.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('budgets.list.deleteSr', ['name' => $row['name']]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </div>

                            <div class="relative mt-2 h-2 rounded-full bg-paper-2" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min($p['percent'], 100) }}"
                                aria-label="{{ __('budgets.list.usageLabel', ['name' => $row['name']]) }}" aria-valuetext="{{ MoneyFormatter::percent($p['percent'], $locale) }}">
                                <span @class(['absolute inset-y-0 left-0 rounded-full', 'bg-danger' => $p['state'] === 'exceeded', 'bg-ink' => $p['state'] !== 'exceeded']) style="width: {{ min($p['percent'], 100) }}%"></span>
                                @if ($p['progress'] !== null)
                                    <span class="absolute -inset-y-1 border-l-2 border-dashed border-accent" style="left: {{ $p['progress'] }}%" aria-hidden="true"></span>
                                @endif
                            </div>

                            <p class="mt-2 flex flex-wrap justify-between gap-x-4 gap-y-1 text-sm text-ink-2">
                                <span>{{ RichText::render(__('budgets.list.spentOfLimit', ['spent' => $money($p['spent'], $code), 'limit' => MoneyFormatter::format($p['limit'], $code, $locale, $masked)]), ['ink' => fn ($inner) => '<span class="figures font-medium text-ink">'.$inner.'</span>']) }}</span>
                                <span @class(['figures', 'text-danger' => $p['remaining'] < 0])>
                                    {{ $p['remaining'] < 0 ? __('budgets.list.exceededBy', ['amount' => $money($p['remaining'], $code)]) : __('budgets.list.remaining', ['amount' => $money($p['remaining'], $code)]) }}
                                </span>
                            </p>
                            @if ($p['phase'] === 'current' && $p['spent'] > 0)
                                <p class="mt-1 flex flex-wrap justify-between gap-x-4 text-xs text-ink-3">
                                    <span @class(['text-accent' => $p['state'] === 'pace'])>{{ __($salary ? 'budgets.period.pace' : 'web.budgets.pace', ['amount' => $money($p['projected'], $code)]) }}</span>
                                    @if ($p['dailyLeft'] > 0)
                                        <span>{{ __('web.budgets.dailyLeft', ['amount' => $money($p['dailyLeft'], $code)]) }}</span>
                                    @endif
                                </p>
                            @endif
                            @if ($p['upcoming'] > 0)
                                <p class="mt-1 text-xs text-ink-3">{{ __('budgets.list.upcoming', ['amount' => $money($p['upcoming'], $code)]) }}</p>
                            @endif
                            @if ($carry !== null)
                                @php
                                    $signed = fn (int $minor) => ($minor < 0 ? '−' : '').$money($minor, $code);
                                    $shownSteps = array_slice($carry->steps, -12, null, true);
                                @endphp
                                <p class="mt-1 text-xs text-ink-3">
                                    @if ($carry->minor === 0)
                                        {{ __('budgets.rollover.zero') }}
                                    @else
                                        {{ RichText::render(__($carry->minor > 0 ? 'budgets.rollover.plus' : 'budgets.rollover.minus', ['amount' => $money($b->amount->minor, $code), 'carried' => $money($carry->minor, $code)]), ['ink' => fn ($inner) => '<span class="figures font-medium text-ink">'.$inner.'</span>']) }}
                                    @endif
                                    @if ($carry->provisional)({{ __('budgets.rollover.provisional') }})@endif
                                    @if ($p['limit'] <= 0)<span class="text-danger">{{ __('budgets.rollover.spentUp') }}</span>@endif
                                </p>
                                @if ($shownSteps !== [])
                                    <details class="mt-1 text-xs text-ink-2">
                                        <summary class="cursor-pointer text-ink-3 hover:text-ink">{{ __('budgets.rollover.trail') }}</summary>
                                        <div class="mt-2 overflow-x-auto" tabindex="0" role="region" aria-label="{{ __('budgets.rollover.trail') }} {{ $row['name'] }}">
                                            <table class="w-full text-right sm:min-w-[26rem]">
                                                <thead class="text-ink-3">
                                                    <tr class="border-b border-rule">
                                                        <th scope="col" class="py-1 pr-2 text-left font-normal">{{ __('budgets.rollover.month') }}</th>
                                                        @foreach (['limit', 'carried', 'spent', 'next'] as $column)
                                                            <th scope="col" @class(['py-1 pl-2 font-normal sm:pl-3', 'max-sm:hidden' => in_array($column, ['limit', 'carried'], true)])>{{ __('budgets.rollover.'.$column) }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($shownSteps as $stepMonth => $step)
                                                        <tr class="border-b border-rule last:border-0">
                                                            <th scope="row" class="py-1 pr-2 text-left font-normal whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($stepMonth.'-01')->locale($locale)->translatedFormat('M Y') }}</th>
                                                            @foreach (['limit', 'carried', 'spent', 'next'] as $column)
                                                                <td @class(['figures py-1 pl-2 whitespace-nowrap sm:pl-3', 'max-sm:hidden' => in_array($column, ['limit', 'carried'], true), 'text-danger' => $step[$column] < 0, 'font-medium text-ink' => $column === 'next' && $step[$column] >= 0])>{{ $signed($step[$column]) }}</td>
                                                            @endforeach
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @if (count($carry->steps) > count($shownSteps))
                                            <p class="mt-1 text-ink-3">{{ __('budgets.rollover.older', ['count' => count($carry->steps) - count($shownSteps)]) }}</p>
                                        @endif
                                    </details>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <aside class="space-y-8">
            <form method="POST" action="{{ $form ? route('budgets.update', $form->id) : route('budgets.store') }}" class="space-y-4" aria-labelledby="butce-baslik">
                @csrf
                @if ($form)
                    @method('PUT')
                @endif
                <h2 id="butce-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('budgets.form.titleEdit') : __('budgets.form.titleNew') }}</h2>
                @if ($categories->isEmpty())
                    <p class="text-sm text-ink-2">{{ __('web.budgets.allBudgeted') }}</p>
                @else
                    <x-ui.select name="category_id" :label="__('budgets.form.category')" required>
                        <option value="">{{ __('budgets.form.categoryPlaceholder') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(\App\View\OldInput::text('category_id', $form?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" :label="__('budgets.form.amount', ['currency' => $form?->amount->currency->value ?? $currency])"
                        :value="$form ? MoneyInput::value($form->amount->minor) : null" inputmode="decimal" autocomplete="off" required
                        :placeholder="__('budgets.form.amountPlaceholder')" :autofocus="(bool) $form" />
                    <x-ui.field name="month" type="month" :label="__('budgets.form.month')" :value="$form?->month->format('Y-m') ?? $key" :hint="$salary ? __('budgets.period.month', ['month' => $monthName, 'range' => $range]) : null" required />
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ $form ? __('budgets.form.update') : __('budgets.form.create') }}</x-ui.button>
                        @if ($form)
                            <x-ui.button variant="link" :href="route('budgets.index', ['ay' => $month->format('Y-m')])">{{ __('budgets.form.cancel') }}</x-ui.button>
                        @endif
                    </div>
                @endif
            </form>

            @if ($form)
                @php
                    $formCode = $form->amount->currency->value;
                    $mode = \App\View\OldInput::text('mode', $rollover?->mode->value ?? 'none');
                @endphp
                <form id="devir" method="POST" action="{{ route('budgets.rollover', $form->id) }}" class="scroll-mt-20 space-y-4" aria-labelledby="devir-baslik">
                    @csrf
                    @method('PUT')
                    <h2 id="devir-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('budgets.rollover.title', ['name' => $form->category?->name ?? __('budgets.list.budgetFallback')]) }}</h2>
                    <p class="text-sm text-ink-2">{{ __('budgets.rollover.note') }}</p>
                    <x-ui.select name="mode" bag="rollover" :label="__('budgets.rollover.mode')" required>
                        @foreach (['none', 'surplus', 'both'] as $option)
                            <option value="{{ $option }}" @selected($mode === $option)>{{ __('budgets.rollover.modes.'.$option) }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="starts" bag="rollover" type="month" :label="__('budgets.rollover.starts')" :value="$rollover?->starts_month->format('Y-m') ?? $key" :hint="__('budgets.rollover.startsHint')" />
                    <x-ui.field name="cap" bag="rollover" :label="__('budgets.rollover.cap', ['currency' => $formCode])" :value="$rollover?->cap_minor !== null ? MoneyInput::value($rollover->cap_minor) : null" :hint="__('budgets.rollover.capHint')" inputmode="decimal" autocomplete="off" />
                    <x-ui.button variant="quiet">{{ __('budgets.rollover.save') }}</x-ui.button>
                </form>
            @elseif ($rows->isNotEmpty() && $rows->every(fn ($r) => $r['carry'] === null))
                <p class="text-sm text-ink-2">{{ __('budgets.rollover.hint') }}</p>
            @endif

            @if ($idleRules->isNotEmpty())
                <section id="bos-devirler" aria-labelledby="bos-devirler-baslik" class="scroll-mt-20">
                    <h2 id="bos-devirler-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('budgets.rollover.idleTitle') }}</h2>
                    <p class="mt-2 text-sm text-ink-2">{{ __('budgets.rollover.idleNote') }}</p>
                    <ul class="mt-2 divide-y divide-rule text-sm">
                        @foreach ($idleRules as $idle)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0 break-words text-ink">{{ $idle->category->name ?? __('budgets.list.budgetFallback') }}</span>
                                <form method="POST" action="{{ route('budgets.rollover.destroy', $idle->category_id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button variant="danger">{{ __('budgets.rollover.remove') }}<span class="sr-only">: {{ $idle->category->name ?? '' }}</span></x-ui.button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section id="donem" aria-labelledby="donem-baslik" class="scroll-mt-20 space-y-4">
                <h2 id="donem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('budgets.period.title') }}</h2>
                @if ($suggested !== null)
                    <form method="POST" action="{{ route('budgets.period') }}" class="rounded-[4px] border border-accent/50 bg-accent-wash px-4 py-3">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="budget_start_day" value="{{ $suggested['day'] }}">
                        <input type="hidden" name="budget_start_shift" value="{{ $suggested['shift'] }}">
                        <p class="text-sm text-ink">{{ __('budgets.period.suggest', [
                            'payments' => $suggested['payments'],
                            'rule' => $dayName($suggested['day']).($suggested['shift'] === 'none' ? '' : ', '.__('budgets.period.shift').': '.__('budgets.period.shifts.'.$suggested['shift'])),
                        ]) }}</p>
                        <x-ui.button variant="quiet" class="mt-2">{{ __('budgets.period.apply') }}</x-ui.button>
                    </form>
                @endif
                <form method="POST" action="{{ route('budgets.period') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <p class="text-sm text-ink-2">{{ __('budgets.period.note') }}</p>
                    <x-ui.select name="budget_start_day" :label="__('budgets.period.day')" required>
                        @for ($d = 1; $d <= 31; $d++)
                            <option value="{{ $d }}" @selected(\App\View\OldInput::text('budget_start_day', $periods->day) === (string) $d)>{{ $dayName($d) }}</option>
                        @endfor
                    </x-ui.select>
                    <x-ui.select name="budget_start_shift" :label="__('budgets.period.shift')" :hint="__('budgets.period.shiftHint')" required>
                        @foreach (\App\Domain\Budget\BudgetPeriods::SHIFTS as $s)
                            <option value="{{ $s }}" @selected(old('budget_start_shift', $periods->shift) === $s)>{{ __('budgets.period.shifts.'.$s) }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button variant="quiet">{{ __('budgets.period.save') }}</x-ui.button>
                </form>
                @if ($salary)
                    @php([$first, $last] = $periods->moveRange($key))
                    <details class="text-sm" @if ($periods->isMoved($key) || $errors->has('starts_on')) open @endif>
                        <summary class="cursor-pointer font-medium text-ink-2 hover:text-ink">{{ __('budgets.period.moveTitle', ['month' => $monthName]) }}</summary>
                        <form method="POST" action="{{ route('budgets.period.move', $key) }}" class="mt-3 space-y-3">
                            @csrf
                            @method('PUT')
                            <x-ui.field name="starts_on" type="date" :label="__('budgets.period.startsOn')" :value="$period->start->toDateString()" :min="$first" :max="$last" :hint="__('budgets.period.moveHint')" required />
                            <x-ui.button variant="quiet">{{ __('budgets.period.move') }}</x-ui.button>
                        </form>
                        @if ($periods->isMoved($key))
                            <form method="POST" action="{{ route('budgets.period.move', $key) }}" class="mt-2">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="starts_on" value="">
                                <x-ui.button variant="link">{{ __('budgets.period.reset', ['date' => $short(\Carbon\CarbonImmutable::parse($periods->ruleStartOf($key)))]) }}</x-ui.button>
                            </form>
                        @endif
                    </details>
                @endif
            </section>
        </aside>
    </div>
</x-layouts.app>

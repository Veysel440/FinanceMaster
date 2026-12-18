{{-- Borçlar (ADR 0043): toplamlar, krediler, kişilerle borç ve alacak. --}}
@use('App\Http\Requests\Web\SaveDebtForm')
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m, string $c) => MoneyFormatter::format($m, $c, $locale, $masked);
    $date = fn ($d, string $f = 'j F Y') => $d->locale($locale)->translatedFormat($f);
    $direction = OldInput::text('direction', 'lent');
    $chosenCurrency = OldInput::text('currency', $currency);
    $account = OldInput::text('account_id');
    $nothing = $loans->isEmpty() && $closedLoans->isEmpty() && $open->isEmpty() && $settled->isEmpty();
@endphp
<x-layouts.app :title="__('debts.title')">
    <x-ui.page-header :title="__('debts.title')" :note="__('debts.note')">
        <x-slot:action>
            <div class="flex flex-wrap gap-2">
                @if ($loans->isNotEmpty())
                    <x-ui.button variant="quiet" :href="route('debts.payoff')">{{ __('debts.payoff.title') }}</x-ui.button>
                @endif
                <x-ui.button :href="route('loans.create')">{{ __('debts.loans.add') }}</x-ui.button>
            </div>
        </x-slot:action>
    </x-ui.page-header>

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($nothing)
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('debts.empty.title') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('debts.empty.text') }}</p>
                    </div>
                </x-ui.sheet>
            @endif

            @foreach ($totals as $code => $t)
                <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                    @foreach (['loans', 'borrowed', 'lent'] as $key)
                        <div class="min-w-0 rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('debts.totals.'.$key) }}</dt>
                            <dd @class(['mt-1 font-serif text-2xl font-semibold break-words', 'text-ink' => $t[$key] > 0, 'text-ink-3' => $t[$key] === 0])>{{ $t[$key] > 0 ? $money($t[$key], $code) : __('debts.totals.none') }}</dd>
                            @if ($key === 'loans' && $t['loans'] > 0)
                                <dd class="mt-0.5 text-xs text-ink-2">{{ __('debts.totals.loansHint', ['monthly' => $money($t['monthly'], $code), 'interest' => $money($t['interest'], $code)]) }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endforeach

            @unless ($nothing)
                <x-ui.sheet :title="__('debts.loans.title')" id="krediler">
                    @if ($loans->isEmpty())
                        <p class="p-4 text-sm text-ink-2">{{ __('debts.loans.empty') }}</p>
                    @else
                        <ul class="divide-y divide-rule">
                            @foreach ($loans as $loan)
                                @php($paid = $loan->paid_earlier + $loan->paid_count)
                                <li class="px-4 py-3">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <a href="{{ route('loans.show', $loan->id) }}" class="min-w-0 font-medium break-words text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ $loan->name }}</a>
                                        <span class="figures shrink-0 text-ink">{{ $money($loan->remaining(), $loan->currency) }}</span>
                                    </div>
                                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-paper-2" aria-hidden="true">
                                        <div class="h-full bg-accent" style="width: {{ intdiv($paid * 100, $loan->totalCount()) }}%"></div>
                                    </div>
                                    <p class="mt-1.5 text-xs text-ink-3">
                                        {{ __('debts.loans.progress', ['paid' => $paid, 'count' => $loan->totalCount()]) }} ·
                                        {{ __('debts.loans.next', ['date' => $date($loan->next_due_on, 'j F')]) }}, <span class="figures">{{ $money($loan->pending($loan->next_due_on)[0]['amount_minor'], $loan->currency) }}</span> ·
                                        {{ __('debts.loans.ends', ['date' => $date($loan->endsOn(), 'F Y')]) }}
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.sheet>

                <x-ui.sheet :title="__('debts.people.title')" id="kisiler">
                    @if ($open->isEmpty())
                        <p class="p-4 text-sm text-ink-2">{{ __('debts.people.empty') }}</p>
                    @endif
                    @foreach (['lent', 'borrowed'] as $side)
                        @continue (! $open->has($side))
                        <h3 class="px-4 pt-3 text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('debts.people.'.$side) }}</h3>
                        <ul class="divide-y divide-rule">
                            @foreach ($open[$side] as $debt)
                                @php($remaining = $debt->remaining())
                                <li class="flex items-baseline justify-between gap-3 px-4 py-2.5">
                                    <div class="min-w-0">
                                        <a href="{{ route('debts.show', $debt->id) }}" class="font-medium break-words text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ DebtText::person($debt->person) }}</a>
                                        <p class="text-xs text-ink-3">
                                            {{ $debt->due_on ? __('debts.people.due', ['date' => $date($debt->due_on)]) : __('debts.people.noDue') }}
                                            @if ($debt->due_on?->lessThan($today->toDateString()))
                                                <x-ui.tag tone="bad" class="ml-1">{{ __('debts.people.overdue') }}</x-ui.tag>
                                            @endif
                                        </p>
                                    </div>
                                    <p class="figures shrink-0 text-right text-ink">
                                        {{ $money($remaining, $debt->currency) }}
                                        @if ($remaining !== $debt->amount_minor)
                                            <span class="block text-xs text-ink-3">{{ __('debts.people.of', ['amount' => $money($debt->amount_minor, $debt->currency)]) }}</span>
                                        @endif
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </x-ui.sheet>

                @if ($closedLoans->isNotEmpty() || $settled->isNotEmpty())
                    <details class="rounded-[4px] border border-rule bg-sheet px-4 py-3">
                        <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('debts.people.settled') }} ({{ $closedLoans->count() + $settled->count() }})</summary>
                        <ul class="mt-2 divide-y divide-rule text-sm">
                            @foreach ($closedLoans as $loan)
                                <li class="flex items-baseline justify-between gap-3 py-2">
                                    <a href="{{ route('loans.show', $loan->id) }}" class="min-w-0 break-words text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ $loan->name }}</a>
                                    <span class="shrink-0 text-xs text-ink-3">{{ __('debts.loans.closedOn', ['date' => $date($loan->closed_on)]) }}</span>
                                </li>
                            @endforeach
                            @foreach ($settled as $debt)
                                <li class="flex items-baseline justify-between gap-3 py-2">
                                    <a href="{{ route('debts.show', $debt->id) }}" class="min-w-0 break-words text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ DebtText::person($debt->person) }}</a>
                                    <span class="figures shrink-0 text-xs text-ink-3">{{ __('debts.people.settledAmount', ['amount' => $money($debt->amount_minor, $debt->currency)]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endunless
        </div>

        <aside>
            <form method="POST" action="{{ route('debts.store') }}" class="space-y-4" aria-labelledby="kisi-baslik">
                @csrf
                <x-form-once />
                <h2 id="kisi-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.person.add') }}</h2>
                <fieldset>
                    <legend class="text-sm font-medium text-ink-2">{{ __('debts.person.direction') }}</legend>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        @foreach (['lent', 'borrowed'] as $option)
                            <label class="flex cursor-pointer items-center gap-2 rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-sm text-ink transition-colors hover:border-ink-3 has-checked:border-accent has-checked:font-medium">
                                <input type="radio" name="direction" value="{{ $option }}" required class="accent-accent" @checked($direction === $option)>
                                {{ __('debts.person.'.$option) }}
                            </label>
                        @endforeach
                    </div>
                    @error('direction')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </fieldset>
                <x-ui.field name="person" :label="__('debts.person.name')" maxlength="80" autocomplete="off" required :placeholder="__('debts.person.namePlaceholder')" />
                <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
                    <x-ui.field name="amount" :label="__('debts.person.amount')" inputmode="decimal" autocomplete="off" required />
                    <x-ui.select name="currency" :label="__('debts.person.currency')">
                        @foreach ($currencies as $c)
                            <option value="{{ $c->value }}" @selected($chosenCurrency === $c->value)>{{ $c->value }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.field name="opened_on" type="date" :label="__('debts.person.date')" :value="$today->toDateString()" required :min="SaveDebtForm::EARLIEST" :max="$today->toDateString()" />
                <x-ui.field name="due_on" type="date" :label="__('debts.person.due').' '.__('debts.person.optional')" :max="SaveDebtForm::LATEST" :hint="__('debts.person.dueHint')" />
                <x-ui.select name="account_id" :label="__('debts.person.account').' '.__('debts.person.optional')" :hint="__('debts.person.accountHint')">
                    <option value="">{{ __('debts.person.noAccount') }}</option>
                    @foreach ($accounts as $a)
                        <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }} · {{ $a->currency }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="note" :label="__('debts.person.note').' '.__('debts.person.optional')" maxlength="120" autocomplete="off" />
                <x-ui.button class="w-full">{{ __('debts.person.submit') }}</x-ui.button>
            </form>
        </aside>
    </div>
</x-layouts.app>

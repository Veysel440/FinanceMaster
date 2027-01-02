{{-- Kredi (ADR 0043): kalan borç, ödeme planı, ara ödeme ve erken kapama. --}}
@use('App\Http\Requests\Web\PayLoanForm')
@use('App\View\MoneyFormatter')
@use('App\View\OldInput')
@use('App\View\PercentText')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $loan->currency, $locale, $masked);
    $date = fn ($d, string $f = 'j F Y') => $d->locale($locale)->translatedFormat($f);
    $schedule = $loan->schedule();
    $open = $loan->isOpen();
    $pending = $loan->pending();
    $next = $open ? $schedule->payment($loan->paid_count + 1) : null;
    $last = $loan->payments->last();
    $effect = OldInput::text('effect', 'shorter');
    $rows = [];
    foreach ($pending as $i => $p) {
        $n = $loan->paid_count + 1 + $i;
        $rows[] = [...$p, ...$schedule->payment($n), 'left' => $schedule->balance($n)];
    }
@endphp
<x-layouts.app :title="$loan->name">
    <p class="mb-2 text-sm"><a href="{{ route('debts.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('debts.back') }}</a></p>
    <x-ui.page-header :title="$loan->name" :note="$open ? __('debts.loans.progress', ['paid' => $loan->paid_earlier + $loan->paid_count, 'count' => $loan->totalCount()]) : __('debts.loan.finished', ['date' => $date($loan->closed_on)])">
        @if ($open)
            <x-slot:action><x-ui.button variant="quiet" :href="route('debts.payoff')">{{ __('debts.payoff.title') }}</x-ui.button></x-slot:action>
        @endif
    </x-ui.page-header>

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror
    @if ($open && $loan->account->isArchived())
        <x-ui.alert tone="danger" class="mb-6">{{ __('debts.loan.archived') }}</x-ui.alert>
    @endif
    @if ($duplicate)
        <x-ui.alert tone="info" class="mb-6">{{ __('debts.loan.duplicate', ['name' => $duplicate->description ?: $duplicate->category?->name]) }} <a href="{{ route('recurring.index') }}" class="font-medium text-accent underline underline-offset-2">{{ __('debts.loan.duplicateAction') }}</a></x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($open)
                <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['remaining', $money($loan->remaining()), __('debts.loan.remainingHint', ['amount' => $money($loan->principal_minor)])],
                        ['monthly', $money($next['amount']), __('debts.loan.monthlyHint', ['date' => $date($loan->next_due_on, 'j F'), 'principal' => $money($next['principal']), 'interest' => $money($next['interest'])])],
                        ['ends', $date($loan->endsOn(), 'F Y'), __('debts.loan.endsHint', ['count' => count($pending)])],
                        ['interest', $money($schedule->interestAfter($loan->paid_count)), $schedule->basisPoints() === 0 ? __('debts.loan.free') : __('debts.loan.interestHint', ['rate' => PercentText::basisPoints($schedule->basisPoints())])],
                    ] as [$key, $value, $hint])
                        <div class="stat-tile min-w-0 rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('debts.loan.'.$key) }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold break-words text-ink">{{ $value }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-2">{{ $hint }}</dd>
                        </div>
                    @endforeach
                </dl>

                <x-ui.sheet :title="__('debts.schedule.upcoming')" id="plan">
                    <div class="px-4 pb-3">
                        @include('debts.partials.schedule', ['rows' => array_slice($rows, 0, 6)])
                        @if (count($rows) > 6)
                            <details class="mt-2">
                                <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('debts.schedule.all', ['count' => count($rows)]) }}</summary>
                                @include('debts.partials.schedule', ['rows' => array_slice($rows, 6)])
                            </details>
                        @endif
                    </div>
                </x-ui.sheet>
            @endif

            @if ($loan->payments->isNotEmpty())
                <x-ui.sheet :title="__('debts.schedule.paid')" id="odenen">
                    @if ($last->plan_before !== null)
                        <x-slot:aside>
                            <form method="POST" action="{{ route('loans.undo', $loan->id) }}" x-data="confirmSubmit" data-confirm="{{ __('debts.schedule.confirmUndo') }}" x-on:submit="check">
                                @csrf
                                @method('DELETE')
                                <x-ui.button variant="link">{{ __('debts.schedule.undo') }}</x-ui.button>
                            </form>
                        </x-slot:aside>
                    @endif
                    <ul class="divide-y divide-rule">
                        @foreach ($loan->payments->reverse()->take(12) as $p)
                            @include('debts.partials.payment', ['p' => $p])
                        @endforeach
                    </ul>
                    @if ($loan->payments->count() > 12)
                        <details class="border-t border-rule px-4 py-3">
                            <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">+{{ $loan->payments->count() - 12 }}</summary>
                            <ul class="-mx-4 divide-y divide-rule">
                                @foreach ($loan->payments->reverse()->skip(12) as $p)
                                    @include('debts.partials.payment', ['p' => $p])
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </x-ui.sheet>
            @endif
        </div>

        <aside class="side-column space-y-8">
            @if ($open)
                <form method="POST" action="{{ route('loans.pay', $loan->id) }}" class="space-y-4" aria-labelledby="ara-baslik">
                    @csrf
                    <x-form-once />
                    <h2 id="ara-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.extra.title') }}</h2>
                    <x-ui.field name="amount" :label="__('debts.extra.amount').' ('.$loan->currency.')'" inputmode="decimal" autocomplete="off" required />
                    <x-ui.field name="paid_on" type="date" :label="__('debts.extra.date')" :value="$today->toDateString()" required :min="($last?->paid_on ?? $loan->opened_on)->toDateString()" :max="$today->toDateString()" />
                    <fieldset>
                        <legend class="text-sm font-medium text-ink-2">{{ __('debts.extra.effect') }}</legend>
                        <div class="mt-1 space-y-2">
                            @foreach (PayLoanForm::EFFECTS as $option)
                                <label class="flex cursor-pointer items-center gap-2 rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-sm text-ink transition-colors hover:border-ink-3 has-checked:border-accent has-checked:font-medium">
                                    <input type="radio" name="effect" value="{{ $option }}" required class="accent-accent" @checked($effect === $option)>
                                    {{ __('debts.extra.'.$option) }}
                                </label>
                            @endforeach
                        </div>
                        @error('effect')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </fieldset>
                    <p class="text-xs text-ink-3">{{ __('debts.extra.hint') }} {{ __('debts.extra.approx') }}</p>
                    <x-ui.button class="w-full">{{ __('debts.extra.submit') }}</x-ui.button>
                </form>
            @endif

            <form method="POST" action="{{ route('loans.update', $loan->id) }}" class="space-y-4" aria-labelledby="kredi-duzenle-baslik">
                @csrf
                @method('PUT')
                <h2 id="kredi-duzenle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.loan.edit') }}</h2>
                <x-ui.field name="name" :label="__('debts.loan.name')" :value="$loan->name" maxlength="80" autocomplete="off" required />
                @include('debts.partials.loan-account')
                <p class="text-xs text-ink-3">{{ __('debts.loan.editHint') }}</p>
                <x-ui.button variant="quiet">{{ __('debts.loan.save') }}</x-ui.button>
            </form>

            <form method="POST" action="{{ route('loans.destroy', $loan->id) }}" x-data="confirmSubmit" data-confirm="{{ __('debts.loan.confirmDelete', ['name' => $loan->name]) }}" x-on:submit="check">
                @csrf
                @method('DELETE')
                <x-ui.button variant="danger"><x-icon name="trash-2" :size="15" />{{ __('debts.loan.delete') }}</x-ui.button>
                <p class="mt-1 px-2 text-xs text-ink-3">{{ __('debts.loan.deleteHint') }}</p>
            </form>
        </aside>
    </div>
</x-layouts.app>

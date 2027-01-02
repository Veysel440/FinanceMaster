{{-- "Fazladan ödersem?" (ADR 0043). Veritabanına yazmaz. --}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $currency = OldInput::text('currency', $input['currency'] ?? $currencies->first());
    $shown = $input['currency'] ?? $currency;
    $money = fn (int $m) => MoneyFormatter::format($m, $shown, $locale, $masked);
    $month = fn ($d) => $d->locale($locale)->translatedFormat('F Y');
    $typed = fn (string $key) => $masked || empty($input[$key]) ? null : MoneyInput::value($input[$key]);
@endphp
<x-layouts.app :title="__('debts.payoff.title')">
    <p class="mb-2 text-sm"><a href="{{ route('debts.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('debts.back') }}</a></p>
    <x-ui.page-header :title="__('debts.payoff.title')" :note="__('debts.payoff.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div @class(['min-w-0 space-y-6', 'max-xl:order-last' => $result === null || $errors->any()])>
            @if ($result === null)
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('debts.payoff.start') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('debts.payoff.startText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                @foreach ($result['plans'] as $key => $plan)
                    @php($single = count($result['plans']) === 1)
                    <section aria-labelledby="yol-{{ $key }}" @class(['rounded-[4px] border bg-sheet p-4', 'border-accent' => ! $single && $key === $result['best'], 'border-rule' => $single || $key !== $result['best']])>
                        <h2 id="yol-{{ $key }}" class="flex flex-wrap items-baseline gap-2 font-serif text-lg font-semibold text-ink">
                            {{ __('debts.payoff.'.($single ? 'extra' : $key)) }}
                            @if (! $single && $key === $result['best'])
                                <x-ui.tag tone="accent" class="font-sans">{{ __('debts.payoff.best') }}</x-ui.tag>
                            @endif
                        </h2>
                        <p class="figures mt-2 font-serif text-2xl font-semibold break-words text-ink">{{ __('debts.payoff.saved', ['amount' => $money($plan['interest_saved'])]) }}</p>
                        <p class="figures mt-1 text-sm text-ink-2">
                            {{ $plan['months_saved'] > 0 ? __('debts.payoff.sooner', ['count' => $plan['months_saved']]) : __('debts.payoff.sameMonth') }}.
                            {{ __('debts.payoff.ends', ['date' => $month($plan['ends_on']), 'interest' => $money($plan['interest'])]) }}
                        </p>
                        @unless ($single)
                            <p class="mt-2 text-sm text-ink-2">{{ __('debts.payoff.'.$key.'Why') }}</p>
                            <h3 class="mt-3 text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('debts.payoff.order') }}</h3>
                            <ol class="mt-1 divide-y divide-rule text-sm">
                                @foreach ($plan['loans'] as $row)
                                    <li class="flex items-baseline justify-between gap-3 py-1.5">
                                        <span class="min-w-0 break-words text-ink">{{ $loop->iteration }}. {{ $row['loan']->name }}</span>
                                        <span class="shrink-0 text-ink-2">{{ $month($row['ends_on']) }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endunless
                    </section>
                @endforeach
                <p class="figures text-sm text-ink-2"><span class="font-medium text-ink">{{ __('debts.payoff.now') }}:</span> {{ __('debts.payoff.nowText', ['date' => $month($result['base']['ends_on']), 'interest' => $money($result['base']['interest'])]) }}</p>
            @endif
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ route('debts.payoff.run') }}" class="space-y-4" aria-labelledby="fazla-baslik">
                @csrf
                <h2 id="fazla-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.payoff.form') }}</h2>
                @if ($currencies->count() > 1)
                    <x-ui.select name="currency" :label="__('debts.person.currency')">
                        @foreach ($currencies as $c)
                            <option value="{{ $c }}" @selected($currency === $c)>{{ $c }}</option>
                        @endforeach
                    </x-ui.select>
                @else
                    <input type="hidden" name="currency" value="{{ $currencies->first() }}">
                @endif
                <x-ui.field name="monthly" :label="__('debts.payoff.monthly')" :value="$typed('monthly')" inputmode="decimal" autocomplete="off" />
                <x-ui.field name="once" :label="__('debts.payoff.once')" :value="$typed('once')" inputmode="decimal" autocomplete="off" />
                <x-ui.button class="w-full">{{ __('debts.payoff.submit') }}</x-ui.button>
            </form>

            <section aria-labelledby="yontem-baslik" class="text-sm">
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.payoff.method') }}</h2>
                @if ($loans->count() > 1)<p class="mt-2 text-ink-2">{{ __('debts.payoff.methodRoll') }}</p>@endif
                <p class="mt-2 text-ink-2">{{ __('debts.payoff.methodBank') }}</p>
                <p class="mt-2 text-ink-2">{{ __('debts.payoff.methodAdvice') }}</p>
            </section>
        </aside>
    </div>
</x-layouts.app>

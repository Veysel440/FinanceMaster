{{-- "Borçtan çıkış planı" (ADR 0084). Yalnızca izlenen plan kaydedilir. --}}
@use('App\Domain\Card\CardRules')
@use('App\Domain\Card\Restructuring')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    // Borcun bittiği ay: 1 = ilk ödeme ayı.
    $month = fn (int $months) => $start->addMonths($months - 1)->locale($locale)->translatedFormat('F Y');
    $restructureUntil = \Carbon\CarbonImmutable::parse(Restructuring::LAST_DAY)->locale($locale)->translatedFormat('j F Y');
    $names = array_column($cards, 'name', 'id');
    $rateError = collect($cards)->contains(fn ($c) => $errors->has('rate_'.$c['id']));
@endphp
<x-layouts.app :title="__('cards.payoff.title')">
    <p class="mb-2 text-sm"><a href="{{ route('cards.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('cards.trial.back') }}</a></p>
    <x-ui.page-header :title="__('cards.payoff.title')" :note="__('cards.payoff.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror
    @if ($tracked !== null)
        @include('cards.partials.tracked')
    @endif

    @if ($without_limit !== [])
        <x-ui.alert tone="info" class="mb-6">
            {{ __('cards.payoff.noLimit') }}
            @foreach ($without_limit as $c)
                <a href="{{ route('accounts.index', ['duzenle' => $c['id']]) }}#hesap-baslik" class="font-medium text-accent underline underline-offset-2">{{ $c['name'] }}</a>{{ $loop->last ? '' : ',' }}
            @endforeach
        </x-ui.alert>
    @endif

    @if ($cards !== [])
        <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
            {{-- Telefonda sonuç, deneme yapıldıysa formdan önce gelir. --}}
            <div @class(['min-w-0 space-y-6', 'max-xl:order-last' => $result === null || $errors->any()])>
                @if ($result === null)
                    <x-ui.sheet>
                        <div class="p-6">
                            <p class="font-serif text-lg text-ink">{{ __('cards.payoff.start') }}</p>
                            <p class="mt-1 text-sm text-ink-2">{{ __('cards.payoff.startText') }}</p>
                        </div>
                    </x-ui.sheet>
                @else
                    @if ($result['plans'] === [])
                        <section aria-labelledby="yetmiyor" class="rounded-[4px] border border-danger bg-sheet p-4">
                            <h2 id="yetmiyor" class="font-serif text-lg font-semibold text-ink">{{ __('cards.payoff.short') }}</h2>
                            <p class="figures mt-2 text-ink">{{ __('cards.payoff.shortText', ['amount' => $money($result['least'])]) }}</p>
                            <p class="mt-1 text-sm text-ink-2">{{ __('cards.payoff.shortWhy') }}</p>
                        </section>
                    @endif
                    @foreach ($result['plans'] as $key => $plan)
                        @php
                            $single = count($result['plans']) === 1;
                            $sooner = max(0, $result['minimum']['months'] - $plan['months']);
                            $less = max(0, $result['minimum']['interest'] - $plan['interest']);
                        @endphp
                        <section aria-labelledby="yol-{{ $key }}" @class(['rounded-[4px] border bg-sheet p-4', 'border-accent' => ! $single && $key === $result['best'], 'border-rule' => $single || $key !== $result['best']])>
                            <h2 id="yol-{{ $key }}" class="figures flex flex-wrap items-baseline gap-2 font-serif text-lg font-semibold text-ink">
                                {{ $single ? __('cards.payoff.monthlyPlan', ['amount' => $money($input['monthly'])]) : __('cards.payoff.'.$key) }}
                                @if (! $single && $key === $result['best'])
                                    <x-ui.tag tone="accent" class="font-sans">{{ __('debts.payoff.best') }}</x-ui.tag>
                                @endif
                            </h2>
                            <p class="figures mt-2 font-serif text-2xl font-semibold break-words text-ink">{{ __('cards.payoff.ends', ['date' => $month($plan['months'])]) }}</p>
                            <p class="figures mt-1 text-sm text-ink-2">
                                {{ $plan['interest'] === 0 ? __('cards.payoff.noInterest') : __('cards.payoff.interest', ['amount' => $money($plan['interest'])]) }}
                                @if ($sooner + $less > 0)
                                    {{ trans_choice('cards.payoff.saved', $sooner, ['count' => $sooner, 'amount' => $money($less)]) }}
                                @endif
                            </p>
                            @if (count($cards) > 1)
                                <table class="figures mt-4 w-full text-sm">
                                    <caption class="sr-only">{{ __('cards.payoff.tableCaption') }}</caption>
                                    <thead>
                                        <tr class="border-b border-rule text-left text-xs text-ink-3">
                                            <th scope="col" class="py-1.5 pr-3 font-medium">{{ __('cards.form.card') }}</th>
                                            <th scope="col" class="py-1.5 pr-3 text-right font-medium">{{ __('cards.payoff.firstPayment', ['month' => $start->locale($locale)->translatedFormat('F')]) }}</th>
                                            <th scope="col" class="py-1.5 text-right font-medium">{{ __('cards.payoff.endsColumn') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-rule">
                                        @foreach ($plan['finished'] as $id => $months)
                                            <tr>
                                                <th scope="row" class="py-1.5 pr-3 text-left font-normal break-words text-ink">{{ $names[$id] }}</th>
                                                <td class="py-1.5 pr-3 text-right text-ink">{{ $money($plan['first'][$id]) }}</td>
                                                <td class="py-1.5 text-right text-ink-2">{{ $month($months) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                            <form method="POST" action="{{ route('cards.payoff.track') }}" class="mt-4">
                                @csrf
                                <input type="hidden" name="order" value="{{ $key }}">
                                <x-ui.button variant="quiet">{{ __('cards.payoff.track') }}</x-ui.button>
                            </form>
                        </section>
                    @endforeach
                    @if ($result['plans'] !== [])
                        <p class="text-sm text-ink-3">{{ __('cards.payoff.trackHint') }}</p>
                    @endif
                    <p class="figures text-sm text-ink-2"><span class="font-medium text-ink">{{ __('cards.payoff.minimum') }}:</span>
                        {{ __('cards.payoff.minimumText', ['date' => $month($result['minimum']['months']), 'interest' => $money($result['minimum']['interest'])]) }}
                        @if ($result['plans'] !== []){{ __('cards.payoff.least', ['amount' => $money($result['least'])]) }}@endif
                    </p>
                    @if ($restructured !== [])
                        <section aria-labelledby="yapilandirma" class="rounded-[4px] border border-rule bg-sheet p-4">
                            <h2 id="yapilandirma" class="font-serif text-lg font-semibold text-ink">{{ __('cards.payoff.restructure') }}</h2>
                            <p class="mt-1 text-sm text-ink-2">{{ __('cards.payoff.restructureText', ['date' => $restructureUntil]) }}</p>
                            <p class="figures mt-2 text-sm text-ink">{{ __('cards.payoff.restructureDebt', ['amount' => $money(array_sum(array_column($cards, 'debt')) + array_sum(array_column($cards, 'pending')))]) }}</p>
                            @include('cards.partials.restructured', ['terms' => $restructured, 'caption' => __('cards.payoff.restructure'), 'fits' => $input['monthly']])
                            @if ($perCard !== [])
                                <details class="mt-3">
                                    <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('cards.payoff.restructureCards') }}</summary>
                                    @foreach ($perCard as $c)
                                        <h3 class="mt-3 text-sm font-medium break-words text-ink">{{ $c['name'] }}</h3>
                                        @include('cards.partials.restructured', ['terms' => $c['terms'], 'caption' => $c['name'], 'fits' => null])
                                    @endforeach
                                </details>
                            @endif
                            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-ink-2">
                                <li>{{ __('cards.payoff.restructureWho') }}</li>
                                <li>{{ __('cards.payoff.restructureRate', ['rate' => MarketRateText::change(Restructuring::RATE, $locale)]) }}</li>
                                <li>{{ __('cards.payoff.restructureAfter') }}</li>
                            </ul>
                        </section>
                    @endif
                @endif
            </div>

            <aside class="side-column space-y-8">
                <form method="POST" action="{{ route('cards.payoff.run') }}" class="space-y-4" aria-labelledby="plan-baslik">
                    @csrf
                    <h2 id="plan-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cards.payoff.form') }}</h2>
                    <dl class="figures grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm text-ink-2">
                        @foreach ($cards as $c)
                            <dt class="min-w-0 break-words">{{ $c['name'] }}</dt><dd class="text-right text-ink">{{ $money($c['debt']) }}</dd>
                        @endforeach
                    </dl>
                    <x-ui.field name="monthly" :label="__('cards.payoff.monthly')" :hint="__('cards.payoff.monthlyHint')" :value="$masked || $input === null ? null : MoneyInput::value($input['monthly'])" inputmode="decimal" autocomplete="off" required />
                    {{-- Örnek oran borcun büyüklüğünü ele verir; gizlilik modunda yazılmaz. --}}
                    <details @if ($rateError || ($input['rates'] ?? []) !== []) open @endif>
                        <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('cards.payoff.rates') }}</summary>
                        <div class="mt-3 space-y-3">
                            @foreach ($cards as $c)
                                <x-ui.field :name="'rate_'.$c['id']" :label="__('cards.payoff.rateOf', ['name' => $c['name']])" :value="isset($input['rates'][$c['id']]) ? MoneyInput::value($input['rates'][$c['id']]) : null"
                                    :placeholder="$masked ? null : MoneyInput::value(CardRules::maxRate($c['debt'] + $c['pending']))" inputmode="decimal" autocomplete="off" />
                            @endforeach
                            <p class="text-xs text-ink-3">{{ __('cards.payoff.ratesHint') }}</p>
                        </div>
                    </details>
                    <x-ui.button class="w-full">{{ __('debts.payoff.submit') }}</x-ui.button>
                </form>

                <section aria-labelledby="yontem-baslik" class="space-y-2 text-sm text-ink-2">
                    <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.payoff.method') }}</h2>
                    <p>{{ __('cards.payoff.methodSpending') }}</p>
                    <p>{{ __('cards.payoff.methodMinimum') }}</p>
                    <p>{{ __('cards.payoff.methodRate', ['low' => MarketRateText::change(CardRules::maxRate(0), $locale), 'mid' => MarketRateText::change(CardRules::maxRate(40_000_00), $locale), 'high' => MarketRateText::change(CardRules::maxRate(PHP_INT_MAX), $locale)]) }}</p>
                    <p>{{ __('cards.payoff.methodEstimate') }}</p>
                </section>
            </aside>
        </div>
    @endif
</x-layouts.app>

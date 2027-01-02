{{--
    Kartlar: ilk ödenmesi gereken kart önce. Her kartta borç, limit çubuğu
    (borç / bekleyen taksit / kullanılabilir), son ekstre ve açık dönem, o
    kartın taksitli alışverişleri. Altta 12 aylık taksit yükü; yanda taksitli
    alışveriş formu (tek kullanımlık belirteç).
--}}
@use('App\Domain\Card\InstallmentSchedule')
@use('App\Models\InstallmentPlan')
@use('App\Services\Insights\CardUrgency')
@use('App\View\ChartScale')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m, string $c) => MoneyFormatter::format($m, $c, $locale, $masked);
    $date = fn ($d, string $f = 'j F') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($f);
    $cardAccounts = collect($cards)->mapWithKeys(fn ($c) => [$c['account_id'] => $c]);
    $chosenCard = (int) old('account_id', $trial['account_id'] ?? $cards[0]['account_id'] ?? 0);
@endphp
<x-layouts.app :title="__('cards.title')">
    <x-ui.page-header :title="__('cards.title')" :note="__('cards.note')">
        @if ($cards !== [])
            <x-slot:action>
                <div class="flex flex-wrap gap-2">
                    @if ($tracksPayoff || collect($cards)->contains(fn ($c) => $c['currency'] === 'TRY' && $c['debt_minor'] + $c['pending_installments_minor'] > 0))
                        <x-ui.button variant="quiet" :href="route('cards.payoff')">{{ __('cards.payoff.title') }}</x-ui.button>
                    @endif
                    <x-ui.button variant="quiet" :href="route('cards.trial')">{{ __('cards.trial.title') }}</x-ui.button>
                </div>
            </x-slot:action>
        @endif
    </x-ui.page-header>

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    @if ($cards === [])
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('cards.empty.title') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('cards.empty.hint') }}</p>
                <x-ui.button variant="quiet" class="mt-4" :href="route('accounts.index').'#hesap-baslik'">{{ __('cards.empty.action') }}</x-ui.button>
            </div>
        </x-ui.sheet>
    @else
        <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="space-y-8">
                @foreach ($cards as $card)
                    @php
                        $cur = $card['currency'];
                        $s = $card['last_statement'];
                        $p = $card['current_period'];
                        $cardPlans = $plans->get($card['account_id'], collect());
                        [$active, $finished] = $cardPlans->partition(fn ($plan) => $plan->status === InstallmentPlan::ACTIVE);
                        $seg = $card['limit_minor'] !== null ? CardUrgency::segments($card['debt_minor'], $card['pending_installments_minor'], $card['limit_minor']) : null;
                    @endphp
                    <section aria-labelledby="kart-{{ $card['account_id'] }}" @class(['rounded-[4px] border bg-sheet', 'border-danger' => $card['urgency'] === 'late', 'border-rule' => $card['urgency'] !== 'late'])>
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-rule px-4 py-3">
                            <h2 id="kart-{{ $card['account_id'] }}" class="min-w-0 flex-1 truncate font-serif text-lg font-semibold text-ink">{{ $card['name'] }}</h2>
                            @if ($card['urgency'] === 'late')
                                <x-ui.tag tone="bad">{{ __('web.cards.late') }}</x-ui.tag>
                            @elseif ($card['urgency'] === 'due')
                                <x-ui.tag tone="accent">{{ __('web.cards.dueSoon') }}</x-ui.tag>
                            @endif
                        </div>

                        <div class="space-y-5 p-4">
                            <div>
                                <p class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cards.card.debt') }}</p>
                                <p class="figures font-serif text-3xl font-semibold text-ink">{{ $money($card['debt_minor'], $cur) }}</p>
                                @if (($card['carried_over_minor'] ?? 0) > 0)
                                    <p @class(['figures mt-1 text-sm', 'text-danger font-medium' => $card['past_due'], 'text-ink-2' => ! $card['past_due']])>{{ __('cards.card.carriedOver', ['amount' => $money($card['carried_over_minor'], $cur)]) }}</p>
                                @endif
                                @if ($seg)
                                    <div class="reveal mt-2 h-2.5 rounded-full bg-paper-2 dark:bg-rule" role="img"
                                        aria-label="{{ $masked ? __('cards.card.available') : __('cards.card.limitLabel', ['debt' => $money($card['debt_minor'], $cur), 'pending' => $money($card['pending_installments_minor'], $cur), 'available' => $money(max(0, $card['available_minor']), $cur)]) }}">
                                        <span class="grow-across flex h-full gap-0.5 overflow-hidden rounded-full">
                                            <span class="bg-ink" style="width: {{ $seg['debt'] }}%"></span>
                                            <span class="rounded-r-full bg-accent" style="width: {{ $seg['pending'] }}%"></span>
                                        </span>
                                    </div>
                                    <p class="figures mt-1.5 flex flex-wrap gap-x-4 text-xs text-ink-2">
                                        <span><span class="mr-1 inline-block size-2 rounded-full bg-ink" aria-hidden="true"></span>{{ __('cards.card.legendDebt') }}</span>
                                        <span><span class="mr-1 inline-block size-2 rounded-full bg-accent" aria-hidden="true"></span>{{ __('cards.card.legendPending') }} {{ $money($card['pending_installments_minor'], $cur) }}</span>
                                        <span>{{ __('cards.card.available') }} <strong class="font-semibold text-ink">{{ $money(max(0, $card['available_minor']), $cur) }}</strong></span>
                                    </p>
                                @else
                                    <p class="mt-1 text-xs text-ink-3">{{ __('cards.card.noLimit') }}</p>
                                @endif
                            </div>

                            @if ($s && $p)
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div class="rounded-[3px] bg-paper-2 p-3 text-sm">
                                        <p class="font-medium text-ink">{{ __('cards.card.lastStatement') }} <span class="font-normal text-ink-3">· {{ __('cards.card.closedOn', ['date' => $date($s['closing_on'])]) }}</span></p>
                                        <dl class="figures mt-2 grid grid-cols-[1fr_auto] gap-y-0.5 text-ink-2">
                                            <dt>{{ __('cards.card.statementAmount') }}</dt><dd class="text-right">{{ $money($s['amount_minor'], $cur) }}</dd>
                                            <dt>{{ __('cards.card.paid') }}</dt><dd class="text-right">{{ $money($s['paid_minor'], $cur) }}</dd>
                                            <dt class="font-medium text-ink">{{ __('cards.card.remaining') }}</dt><dd class="text-right font-semibold text-ink">{{ $money($s['remaining_minor'], $cur) }}</dd>
                                        </dl>
                                        <p @class(['mt-2 text-xs', 'text-danger font-medium' => $s['remaining_minor'] > 0 && $s['days_left'] < 0, 'text-ink-3' => $s['remaining_minor'] === 0 || $s['days_left'] >= 0])>
                                            {{ __('cards.card.dueOn', ['date' => $date($s['due_on'])]) }} ·
                                            @if ($s['remaining_minor'] === 0)
                                                {{ __('cards.card.settled') }}
                                            @elseif ($s['days_left'] < 0)
                                                {{ __('cards.card.late') }}
                                            @else
                                                {{ trans_choice('cards.card.daysLeft', $s['days_left'], ['count' => $s['days_left']]) }}
                                            @endif
                                        </p>
                                    </div>
                                    <div class="rounded-[3px] border border-rule p-3 text-sm">
                                        <p class="font-medium text-ink">{{ __('cards.card.openPeriod') }} <span class="font-normal text-ink-3">· {{ __('cards.card.periodRange', ['start' => $date($p['start_on']), 'end' => $date($p['closing_on'])]) }}</span></p>
                                        <dl class="figures mt-2 grid grid-cols-[1fr_auto] gap-y-0.5 text-ink-2">
                                            <dt>{{ __('cards.card.spentSoFar') }}</dt><dd class="text-right">{{ $money($p['spent_minor'], $cur) }}</dd>
                                            <dt>{{ __('cards.card.upcomingInstallments') }}</dt><dd class="text-right">{{ $money($p['upcoming_installments_minor'], $cur) }}</dd>
                                            <dt class="font-medium text-ink">{{ __('cards.card.estimated') }}</dt><dd class="text-right font-semibold text-ink">{{ $money($p['spent_minor'] + $p['upcoming_installments_minor'], $cur) }}</dd>
                                        </dl>
                                        <p class="mt-2 text-xs text-ink-3">{{ __('cards.card.dueOn', ['date' => $date($p['due_on'])]) }}</p>
                                    </div>
                                </div>
                            @else
                                <p class="text-sm text-ink-2">{{ __('cards.card.noCycle') }} <a href="{{ route('accounts.index', ['duzenle' => $card['account_id']]) }}#hesap-baslik" class="font-medium text-accent underline underline-offset-2">{{ __('cards.card.setCycle') }}</a></p>
                            @endif

                            <div>
                                <p class="text-sm font-medium text-ink">{{ trans_choice('cards.card.installments', $active->count(), ['count' => $active->count()]) }}</p>
                                @if ($active->isEmpty())
                                    <p class="mt-1 text-sm text-ink-3">{{ __('cards.card.noInstallments') }}</p>
                                @else
                                    <ul class="mt-2 divide-y divide-rule rounded-[3px] border border-rule">
                                        @foreach ($active as $plan)
                                            @include('cards.partials.plan', ['plan' => $plan])
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($finished->isNotEmpty())
                                    <details class="mt-3">
                                        <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ trans_choice('cards.card.finished', $finished->count(), ['count' => $finished->count()]) }}</summary>
                                        <ul class="mt-2 divide-y divide-rule rounded-[3px] border border-rule">
                                            @foreach ($finished as $plan)
                                                @include('cards.partials.plan', ['plan' => $plan])
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </div>
                        </div>
                    </section>
                @endforeach

                <x-ui.sheet :title="__('cards.schedule.title')" id="taksit-takvimi">
                    <div class="p-4">
                        @if ($schedule === [])
                            <p class="text-sm text-ink-2">{{ __('cards.schedule.empty') }}</p>
                        @else
                            <p class="text-xs text-ink-3">{{ __('cards.schedule.hint') }}</p>
                            @foreach ($schedule as $cur => $months)
                                <figure class="mt-4">
                                    <figcaption class="figures flex items-baseline justify-between text-sm">
                                        <span class="font-medium text-ink">{{ __('web.cards.perCurrency', ['currency' => $cur]) }}</span>
                                        <span class="text-ink-2">{{ __('cards.schedule.total', ['amount' => $money(array_sum(array_column($months, 'minor')), $cur)]) }}</span>
                                    </figcaption>
                                    @php
                                        // Bu ay dolu, sonrakiler taralı. Gizlilikte sütun boyu tutarı ele verir; hepsi eşit çizilir.
                                        $bars = array_map(fn (array $m, int $i) => [
                                            'label' => $date($m['month'].'-01', 'M'), 'title' => $date($m['month'].'-01', 'F Y'),
                                            'bars' => [[[$masked ? min(1, $m['minor']) : $m['minor'], $i === 0 ? 'bg-accent' : 'hatch-accent border border-accent/60']]],
                                            'values' => [$money($m['minor'], $cur)],
                                        ], $months, array_keys($months));
                                        $scale = ChartScale::of(...array_column($months, 'minor'));
                                    @endphp
                                    <x-chart.columns class="mt-2" :scale="$masked ? ChartScale::of(2) : $scale" :items="$bars" described height="h-36"
                                        :label="__('cards.schedule.title').', '.$cur" :series="[['label' => __('cards.schedule.monthly'), 'key' => 'size-2.5 rounded-[2px] bg-accent']]"
                                        :tick="$masked ? null : fn (int $v) => MoneyFormatter::compact($v, $cur, $locale)" />
                                </figure>
                            @endforeach
                        @endif
                    </div>
                </x-ui.sheet>
            </div>

            <aside class="side-column">
                <form method="POST" action="{{ route('cards.plans.store') }}" class="space-y-4" aria-labelledby="taksit-baslik"
                    x-data="installmentPreview" data-locale="{{ $locale }}"
                    data-even="{{ __('cards.form.previewEven') }}" data-uneven="{{ __('cards.form.previewUneven') }}" data-empty="{{ __('cards.form.previewEmpty') }}">
                    @csrf
                    <x-form-once />
                    <h2 id="taksit-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cards.form.title') }}</h2>
                    <x-ui.select name="account_id" :label="__('cards.form.card')" x-ref="card" x-on:change="update">
                        @foreach ($cards as $c)
                            <option value="{{ $c['account_id'] }}" data-currency="{{ $c['currency'] }}" data-cycle="{{ $c['statement_day'] ? 1 : 0 }}" @selected($chosenCard === $c['account_id'])>{{ $c['name'] }} · {{ $c['currency'] }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" :label="__('cards.form.amount', ['currency' => $cardAccounts[$chosenCard]['currency'] ?? ''])" inputmode="decimal" autocomplete="off" required
                        :value="$trial && ! $masked ? MoneyInput::value($trial['total']) : null" :placeholder="__('transactions.form.amountPlaceholder')" x-ref="amount" x-on:input="update" />
                    <x-ui.select name="installment_count" :label="__('cards.form.count')" x-ref="count" x-on:change="update">
                        @for ($n = InstallmentSchedule::MIN_COUNT; $n <= InstallmentSchedule::MAX_COUNT; $n++)
                            <option value="{{ $n }}" @selected((int) old('installment_count', $trial['count'] ?? 6) === $n)>{{ $n }}</option>
                        @endfor
                    </x-ui.select>
                    <p class="figures -mt-2 text-sm text-ink-2" aria-live="polite" x-text="preview">{{ __('cards.form.previewEmpty') }}</p>
                    <x-ui.select name="category_id" :label="__('cards.form.category')" required>
                        <option value="">{{ __('cards.form.chooseCategory') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(\App\View\OldInput::text('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="description" :label="__('cards.form.description').' '.__('cards.form.optional')" maxlength="200" :placeholder="__('cards.form.descriptionPlaceholder')" />
                    <x-ui.field name="purchase_date" type="date" :label="__('cards.form.date')" :value="$today->toDateString()" :max="$today->toDateString()" :min="$today->subYears(3)->toDateString()" required />
                    <details @if ($errors->has('already_charged') || old('already_charged')) open @endif class="rounded-[3px] border border-rule">
                        <summary class="cursor-pointer px-3 py-2 text-sm text-ink-2 hover:text-ink">{{ __('cards.form.olderPurchase') }}</summary>
                        <div class="border-t border-rule p-3">
                            <x-ui.field name="already_charged" type="number" :label="__('cards.form.alreadyCharged')" min="0" max="35" inputmode="numeric" :hint="__('cards.form.alreadyChargedHint')" />
                        </div>
                    </details>
                    <p class="text-xs text-ink-3" x-show="noCycle" x-cloak>{{ __('cards.form.noCycleHint') }}</p>
                    <x-ui.button class="w-full">{{ __('cards.form.submit') }}</x-ui.button>
                </form>
            </aside>
        </div>
    @endif
</x-layouts.app>

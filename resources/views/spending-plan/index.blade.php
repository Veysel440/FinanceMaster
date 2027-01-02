{{--
    Harcama planım (ADR 0059): günlük ve haftalık limit, serbest tutar, bugünün
    harcaması, dönemdeki ödemeler ve tercihler. Gelir günü bilinmiyorsa süre sorulur.
--}}
@use('App\Models\SpendingPlanSetting')
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $p = $plan;
    $s = $p['settings'];
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $date = fn ($d, string $fmt = 'j F') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $source = old('source', $s->source);
@endphp
<x-layouts.app :title="__('plan.title')">
    <x-ui.page-header :title="__('plan.title')" :note="__('plan.note')" />
    <x-ui.currency-switch :currencies="$currencies" :current="$currency" route="spending-plan.index" />

    @if ($p['accounts']->isEmpty())
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('plan.empty.title') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('plan.empty.hint') }}</p>
                <x-ui.button variant="quiet" class="mt-4" :href="route('accounts.index').'#hesap-baslik'">{{ __('cashflow.empty.action') }}</x-ui.button>
            </div>
        </x-ui.sheet>
    @else
        <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="space-y-8">
                @if ($p['status'] === 'no_account')
                    <x-ui.alert tone="info">{{ __('plan.noSpendingAccount') }}</x-ui.alert>
                @elseif ($p['status'] === 'needs_period')
                    <x-ui.alert tone="info">{{ __('plan.needsPeriod') }}</x-ui.alert>
                    <form method="post" action="{{ route('spending-plan.update') }}" class="flex flex-wrap gap-2">
                        @csrf @method('put')
                        <input type="hidden" name="currency" value="{{ $currency }}">
                        <input type="hidden" name="source" value="period">
                        @foreach ($p['account_ids'] as $id)<input type="hidden" name="account_ids[]" value="{{ $id }}">@endforeach
                        @foreach ([7, 14, 30] as $n)
                            <x-ui.button variant="quiet" name="period_days" value="{{ $n }}">{{ __('plan.days', ['days' => $n]) }}</x-ui.button>
                        @endforeach
                    </form>
                @else
                    <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <x-ui.stat :tone="$p['daily_minor'] > 0 ? 'accent' : 'danger'" :label="__('plan.daily')" :value="$money($p['daily_minor'])" :note="__('plan.dailyNote', ['days' => $p['days']])" />
                        <x-ui.stat :label="__('plan.weekly')" :value="$money($p['weekly_minor'])" :note="$p['days'] < 7 ? __('plan.weeklyShort', ['days' => $p['days']]) : null" />
                        <x-ui.stat :label="__('plan.free')" :value="$money($p['free_minor'])" :note="__('plan.freeNote', ['date' => $date($p['end'])])" />
                    </dl>

                    <ul class="space-y-2 text-sm text-ink-2">
                        <li>{{ $p['payday'] === null ? trans_choice('plan.periodLeft', $p['days'], ['count' => $p['days']]) : trans_choice('plan.paydayIn', $p['days'], ['count' => $p['days'], 'date' => $date($p['payday'], 'j F l')]) }}
                            @if ($p['source'] === 'detected') {{ __('plan.detected') }}@endif</li>
                        <li>{{ __('plan.spentToday', ['amount' => $money($p['today_spent_minor'])]) }}
                            @if ($p['daily_minor'] > 0 && ! $masked)
                                {{ __($p['today_spent_minor'] <= $p['daily_minor'] ? 'plan.under' : 'plan.over', ['amount' => $money(abs($p['daily_minor'] - $p['today_spent_minor']))]) }}
                            @endif</li>
                        @if ($p['extra_minor'] !== null)
                            <li>{{ __($p['extra_minor'] > 0 ? 'plan.extra' : 'plan.extraNone', ['amount' => $money($p['extra_minor']), 'usual' => $money($p['usual_daily_minor'])]) }}</li>
                        @endif
                        @if ($p['card_plan'])
                            <li><a href="{{ route('cards.payoff') }}" class="font-medium text-accent underline underline-offset-2">{{ __('plan.cardPlan') }}</a></li>
                        @endif
                        @if ($p['limited_by'] !== null)
                            <li>{{ __('plan.limitedBy', ['date' => $date($p['limited_by'])]) }}</li>
                        @endif
                        @if ($p['estimated_count'] > 0)
                            <li><a href="{{ route('recurring.index') }}#bekleyenler" class="font-medium text-accent underline underline-offset-2">{{ trans_choice('plan.estimated', $p['estimated_count'], ['count' => $p['estimated_count']]) }}</a></li>
                        @endif
                    </ul>

                    @if ($p['critical_on'] !== null)
                        <x-ui.alert>{{ __('plan.critical', ['date' => $date($p['critical_on'], 'j F l')]) }} {{ __('plan.lowest', ['date' => $date($p['lowest']['date']), 'amount' => $money($p['lowest']['minor'])]) }}</x-ui.alert>
                    @else
                        <p class="text-sm text-ink-2">{{ __('plan.lowest', ['date' => $date($p['lowest']['date']), 'amount' => $money($p['lowest']['minor'])]) }}</p>
                    @endif

                    <x-ui.sheet :title="__('plan.sum.title')" id="hesap">
                        <dl class="figures divide-y divide-rule px-4 text-sm">
                            @foreach ([
                                ['cash', $p['cash_minor'], '', true],
                                ['income', $p['income_minor'], '+', $p['income_minor'] > 0],
                                ['bills', $p['payments']['bills'], '−', true],
                                ['estimatedBills', $p['payments']['estimated'], '−', $p['payments']['estimated'] > 0],
                                ['loans', $p['payments']['loans'], '−', $p['payments']['loans'] > 0],
                                ['cards', $p['payments']['cards'], '−', $p['payments']['cards'] !== 0],
                                ['debts', $p['payments']['debts'], '−', $p['payments']['debts'] > 0],
                                ['other', $p['payments']['other'], '−', $p['payments']['other'] !== 0],
                                ['savings', $p['savings_minor'], '−', $p['savings_minor'] > 0],
                                ['reserve', $p['reserve_minor'], '−', $p['reserve_minor'] > 0],
                            ] as [$key, $minor, $sign, $show])
                                @if ($show)
                                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-2">{{ __('plan.sum.'.$key) }}</dt><dd class="text-ink">{{ $sign === '−' && $minor < 0 ? '+' : $sign }}{{ $money($sign === '−' ? abs($minor) : $minor) }}</dd></div>
                                @endif
                            @endforeach
                            <div class="flex items-baseline justify-between gap-4 py-2 font-semibold"><dt class="text-ink">{{ __('plan.free') }}</dt><dd @class(['text-danger' => $p['free_minor'] < 0, 'text-ink' => $p['free_minor'] >= 0])>{{ $money($p['free_minor']) }}</dd></div>
                        </dl>
                    </x-ui.sheet>

                    <x-ui.sheet :title="__('plan.items.title')" id="kalemler">
                        <x-slot:aside><a href="{{ route('cashflow.index', ['birim' => $currency]) }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{{ __('cashflow.title') }}<x-icon name="arrow-right" :size="14" /></a></x-slot:aside>
                        @if ($p['items'] === [])
                            <p class="p-4 text-sm text-ink-2">{{ __('plan.items.empty') }}</p>
                        @else
                            <ul class="divide-y divide-rule">
                                @foreach ($p['items'] as $item)
                                    <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                        <time datetime="{{ $item['date'] }}" class="figures w-16 shrink-0 text-xs text-ink-3">{{ $date($item['date'], 'j M') }}</time>
                                        <span class="min-w-0 flex-1">
                                            <span class="block break-words text-ink">{{ DebtText::planned($item['kind'], $item['title']) ?: __('plan.items.kind.'.$item['kind']) }}</span>
                                            <span class="block text-xs text-ink-3">{{ __('plan.items.kind.'.$item['kind']) }}@if ($item['estimated']) · {{ __('plan.items.estimated') }}@endif</span>
                                        </span>
                                        <x-ui.amount :minor="$item['amount_minor']" :currency="$currency" :kind="$item['type']" />
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.sheet>
                @endif
            </div>

            <aside class="side-column space-y-6 text-sm">
                @if ($p['status'] === 'ok')
                    <section aria-labelledby="guven-baslik">
                        <h2 id="guven-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('plan.reliability.title') }}: {{ __('plan.reliability.level.'.$p['reliability']['level']) }}</h2>
                        @foreach ($p['reliability']['reasons'] as $reason)
                            <p class="mt-2 text-ink-2">{{ trans_choice('plan.reliability.reason.'.$reason, $p['history_months'], ['count' => $p['history_months']]) }}</p>
                        @endforeach
                    </section>
                @endif

                <section aria-labelledby="ayar-baslik">
                    <h2 id="ayar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('plan.settings.title') }}</h2>
                    <form method="post" action="{{ route('spending-plan.update') }}" class="mt-3 space-y-4" x-data="planForm">
                        @csrf @method('put')
                        <input type="hidden" name="currency" value="{{ $currency }}">
                        <x-ui.select name="source" :label="__('plan.settings.source')" x-ref="source" x-on:change="sync">
                            @foreach (SpendingPlanSetting::SOURCES as $option)
                                @continue($option === 'rule' && $incomeRules->isEmpty())
                                <option value="{{ $option }}" @selected($source === $option)>{{ __('plan.settings.sources.'.$option) }}</option>
                            @endforeach
                        </x-ui.select>
                        <div x-show="isDate"><x-ui.field name="payday" type="date" :label="__('plan.settings.payday')" :value="$s->payday?->toDateString()" /></div>
                        @if ($incomeRules->isNotEmpty())
                            <div x-show="isRule">
                                <x-ui.select name="recurring_rule_id" :label="__('plan.settings.rule')">
                                    @foreach ($incomeRules as $rule)
                                        <option value="{{ $rule->id }}" @selected((int) old('recurring_rule_id', $s->recurring_rule_id) === $rule->id)>{{ $rule->description ?: $rule->category?->name }}</option>
                                    @endforeach
                                </x-ui.select>
                            </div>
                        @endif
                        <div x-show="isPeriod"><x-ui.field name="period_days" type="number" min="1" :max="SpendingPlanSetting::MAX_DAYS" :label="__('plan.settings.period')" :hint="__('plan.settings.periodHint')" :value="$s->period_days" /></div>
                        @if ($masked)
                            <p class="text-ink-3">{{ __('plan.settings.maskedNote') }}</p>
                        @else
                            <x-ui.field name="reserve" :label="__('plan.settings.reserve', ['currency' => $currency])" :hint="__('plan.settings.reserveHint')" :value="$s->reserve_minor === null ? null : MoneyInput::value($s->reserve_minor)" inputmode="decimal" autocomplete="off" />
                            <x-ui.field name="savings" :label="__('plan.settings.savings', ['currency' => $currency])" :hint="__('plan.settings.savingsHint')" :value="$s->savings_minor === null ? null : MoneyInput::value($s->savings_minor)" inputmode="decimal" autocomplete="off" />
                        @endif
                        <x-ui.account-choices :accounts="$p['accounts']" :selected="$p['account_ids']" :label="__('plan.settings.accounts')" :hint="__('plan.settings.accountsHint')" />
                        <x-ui.button>{{ __('plan.settings.save') }}</x-ui.button>
                    </form>
                </section>

                <details>
                    <summary class="cursor-pointer font-serif text-lg font-semibold text-ink">{{ __('plan.method.title') }}</summary>
                    @foreach (__('plan.method.body') as $paragraph)
                        <p class="mt-2 text-ink-2">{{ $paragraph }}</p>
                    @endforeach
                </details>
            </aside>
        </div>
    @endif
</x-layouts.app>

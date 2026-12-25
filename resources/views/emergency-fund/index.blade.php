{{--
    Acil durum fonum (ADR 0060): fonun kaç ay yettiği, hedef ve eksik, zorunlu
    giderin seyri, katkının etkisi ve tercihler. Zorunlu gider bilinmiyorsa
    rakam yerine ne yapılacağı yazılır.
--}}
@use('App\Models\EmergencyFundSetting')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $f = $fund;
    $s = $f['settings'];
    $e = $f['expense'];
    $ok = $f['status'] === 'ok';
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $month = fn (string $ym) => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $ym)->locale($locale)->translatedFormat('M Y');
    $covered = fn (array $c) => $masked ? '•••' : ($c['months'] > 0 || $c['days'] === 0 ? trans_choice('fund.months', $c['months'], ['count' => $c['months']]) : '').($c['days'] > 0 ? ' '.trans_choice('fund.days', $c['days'], ['count' => $c['days']]) : '');
    $input = fn (?int $minor) => $minor === null ? null : MoneyInput::value($minor);
    $chosenAssets = array_filter((array) old('assets', $s->assets ?? []), is_string(...));
    $peak = $e['history'] === [] ? 1 : max(1, ...array_values($e['history']));
@endphp
<x-layouts.app :title="__('fund.title')">
    <x-ui.page-header :title="__('fund.title')" :note="__('fund.note')" />
    <x-ui.currency-switch :currencies="$currencies" :current="$currency" route="emergency-fund.index" />

    @error('form')<x-ui.alert class="mb-6">{{ $message }}</x-ui.alert>@enderror
    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            @if (! $ok)
                <x-ui.alert tone="info">{{ __('fund.needsExpense') }}
                    <a href="{{ route('expense-classes.index') }}" class="font-medium text-accent underline underline-offset-2">{{ __('fund.classify') }}</a>
                </x-ui.alert>
                <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.stat :label="__('fund.fund')" :value="$money($f['fund_minor'])" />
                </dl>
            @else
                <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-ui.stat tone="accent" :label="__('fund.covers')" :value="trim($covered($f['covered']))" :note="__('fund.coversNote')" />
                    <x-ui.stat :label="__('fund.fund')" :value="$money($f['fund_minor'])" :note="$f['approximate'] ? __('fund.approximate') : null" />
                    <x-ui.stat :label="__('fund.target', ['months' => $f['target_months']])" :value="$money($f['target_minor'])" :note="$f['missing_minor'] > 0 ? __('fund.missing', ['amount' => $money($f['missing_minor'])]) : __('fund.reached')" />
                </dl>

                @unless ($masked)
                    <div>
                        <div class="flex items-baseline justify-between gap-3 text-sm"><span class="text-ink-2">{{ __('fund.progress') }}</span><span class="figures text-ink">{{ MoneyFormatter::percent($f['percent'], $locale) }}</span></div>
                        <div class="mt-1.5 h-2 rounded-full bg-paper-2" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $f['percent'] }}" aria-label="{{ __('fund.progress') }}">
                            <span class="block h-full rounded-full bg-accent" style="width: {{ $f['percent'] }}%"></span>
                        </div>
                    </div>
                @endunless

                @if ($e['source'] === 'records' && $e['unclassified_percent'] >= 20)
                    <x-ui.alert tone="info">{{ $masked ? __('fund.unclassifiedMasked') : __('fund.unclassified', ['percent' => $e['unclassified_percent']]) }}
                        <a href="{{ route('expense-classes.index') }}" class="font-medium text-accent underline underline-offset-2">{{ __('fund.classify') }}</a>
                    </x-ui.alert>
                @endif

                <x-ui.sheet :title="__('fund.need.title')" id="ihtiyac">
                    <dl class="figures divide-y divide-rule px-4 text-sm">
                        <div class="flex items-baseline justify-between gap-4 py-2">
                            <dt class="text-ink-2">{{ __('fund.need.living') }} <span class="block text-xs text-ink-3">{{ $e['source'] === 'manual' ? __('fund.need.manual') : trans_choice('fund.need.average', $e['months'], ['count' => $e['months']]) }}</span></dt>
                            <dd class="text-ink">{{ $money($e['minor']) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-2">{{ __('fund.need.loans') }}</dt><dd class="text-ink">{{ $money($f['loans_minor']) }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2 font-semibold"><dt class="text-ink">{{ __('fund.need.total') }}</dt><dd class="text-ink">{{ $money($f['need_minor']) }}</dd></div>
                    </dl>
                </x-ui.sheet>

                @if ($f['missing_minor'] > 0)
                    <x-ui.sheet :title="__('fund.plan.title')" id="katki">
                        <div class="space-y-3 p-4 text-sm text-ink-2">
                            @if ($f['monthly_minor'] > 0)
                                <p>{{ __('fund.plan.monthly.'.$f['monthly_source'], ['amount' => $money($f['monthly_minor'])]) }}
                                    @if ($f['reached_on'] !== null) {{ __('fund.plan.reached', ['date' => $f['reached_on']->locale($locale)->translatedFormat('F Y')]) }}@else {{ __('fund.plan.tooFar') }}@endif</p>
                                <ul class="space-y-1">
                                    @foreach ($f['projection'] as $step)
                                        <li>{{ __('fund.plan.step', ['months' => $step['months'], 'amount' => $money($step['fund_minor']), 'covered' => trim($covered($step['covered']))]) }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p>{{ __('fund.plan.none') }}</p>
                            @endif
                            @if ($f['goal'] !== null)
                                <p>{{ __('fund.goal.linked') }} <a href="{{ route('goals.show', $f['goal']->id) }}" class="font-medium text-accent underline underline-offset-2">{{ $f['goal']->title }}</a></p>
                            @elseif ($canCreateGoal)
                                <form method="post" action="{{ route('emergency-fund.goal') }}" x-data="confirmSubmit" data-confirm="{{ __('fund.goal.confirm') }}" x-on:submit="check">
                                    @csrf
                                    <x-ui.button variant="quiet">{{ __('fund.goal.create') }}</x-ui.button>
                                </form>
                            @endif
                        </div>
                    </x-ui.sheet>
                @endif
            @endif

            @if (count($e['history']) > 1)
                <x-ui.sheet :title="__('fund.history.title')" id="seyir">
                    <div class="p-4 text-sm">
                        @if ($e['change'] !== null)
                            <p class="mb-3 text-ink-2">{{ __('fund.history.change', ['recent' => $money($e['change']['recent']), 'before' => $money($e['change']['before'])]) }}</p>
                        @endif
                        <ul class="space-y-1.5">
                            @foreach ($e['history'] as $ym => $minor)
                                <li class="grid grid-cols-[5rem_minmax(0,1fr)_auto] items-center gap-3">
                                    <span class="text-xs text-ink-3">{{ $month($ym) }}</span>
                                    <span class="h-1.5 rounded-full bg-paper-2" aria-hidden="true">@unless ($masked)<span class="block h-full rounded-full bg-accent" style="width: {{ max(0, intdiv($minor * 100, $peak)) }}%"></span>@endunless</span>
                                    <span class="figures text-ink-2">{{ $money($minor) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </x-ui.sheet>
            @endif
        </div>

        <aside class="space-y-6 text-sm">
            <section aria-labelledby="ayar-baslik">
                <h2 id="ayar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('fund.settings.title') }}</h2>
                <form method="post" action="{{ route('emergency-fund.update') }}" class="mt-3 space-y-4">
                    @csrf @method('put')
                    <input type="hidden" name="currency" value="{{ $currency }}">
                    <x-ui.field name="target_months" type="number" min="1" :max="EmergencyFundSetting::MAX_MONTHS" list="hedef-aylar" :label="__('fund.settings.months')" :hint="__('fund.settings.monthsHint')" :value="$s->target_months" required />
                    <datalist id="hedef-aylar">@foreach ([1, 3, 6, 9, 12] as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
                    @if ($masked)
                        <p class="text-ink-3">{{ __('plan.settings.maskedNote') }}</p>
                    @else
                        <x-ui.field name="monthly_expense" :label="__('fund.settings.expense', ['currency' => $currency])" :hint="__('fund.settings.expenseHint')" :value="$input($s->expense_minor)" inputmode="decimal" autocomplete="off" />
                        <x-ui.field name="monthly_contribution" :label="__('fund.settings.monthly', ['currency' => $currency])" :hint="__('fund.settings.monthlyHint')" :value="$input($s->monthly_minor)" inputmode="decimal" autocomplete="off" />
                        <x-ui.field name="other_savings" :label="__('fund.settings.other', ['currency' => $currency])" :hint="__('fund.settings.otherHint')" :value="$input($s->extra_minor)" inputmode="decimal" autocomplete="off" />
                    @endif
                    @if ($f['accounts']->isNotEmpty())
                        <x-ui.account-choices :accounts="$f['accounts']" :selected="$f['account_ids']" :label="__('fund.settings.accounts')" :hint="__('fund.settings.accountsHint')" />
                    @endif
                    @if ($f['assets'] !== [])
                        <fieldset>
                            <legend class="text-sm font-medium text-ink-2">{{ __('fund.settings.assets') }}</legend>
                            <div class="mt-1 space-y-1">
                                @foreach ($f['assets'] as $asset)
                                    <label class="flex items-center gap-2 text-ink"><input type="checkbox" name="assets[]" value="{{ $asset->symbol }}" @checked(in_array($asset->symbol, $chosenAssets, true)) class="size-4 accent-accent">{{ __('rates.symbols.'.$asset->symbol) }} <span class="figures ml-auto text-ink-3">≈ {{ $money($asset->value()) }}</span></label>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-ink-3">{{ __('fund.settings.assetsHint') }}</p>
                        </fieldset>
                    @endif
                    <x-ui.button>{{ __('plan.settings.save') }}</x-ui.button>
                </form>
            </section>

            <details>
                <summary class="cursor-pointer font-serif text-lg font-semibold text-ink">{{ __('plan.method.title') }}</summary>
                @foreach (__('fund.method') as $paragraph)
                    <p class="mt-2 text-ink-2">{{ $paragraph }}</p>
                @endforeach
            </details>
        </aside>
    </div>
</x-layouts.app>

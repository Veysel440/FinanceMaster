{{--
    Risk ve kaldıraç hesabı (ADR 0080). Kaydetmez; son hesap oturumda durur, adreste
    tutar görünmez. Gizlilik modunda yazılan sayılar ve tutarlar gizlenir, oranlar kalır.
--}}
@use('App\Domain\Stocks\TradeRisk')
@use('App\Http\Requests\Web\TryStockRiskForm')
@use('App\View\AssetText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $percent = fn (int $points, bool $signed = true) => AssetText::percent($points, $locale, $signed);
    $plain = fn (?int $v) => $v === null || $masked ? null : AssetText::decimal($v, $locale, grouped: false);
    $tone = fn (int $m) => $m < 0 ? 'text-danger' : 'text-income';
@endphp
<x-layouts.app :title="__('stocks.risk.title')">
    <p class="mb-2 flex gap-4 text-sm">
        <a href="{{ route('stocks.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.title') }}</a>
        <a href="{{ route('stocks.terms') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.terms.title') }}</a>
    </p>
    <x-ui.page-header :title="__('stocks.risk.title')" :note="__('stocks.risk.note')" />

    <div class="space-y-12">
        <section id="{{ TryStockRiskForm::RISK }}" aria-labelledby="risk-baslik" class="scroll-mt-20">
            <h2 id="risk-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('stocks.risk.plan.title') }}</h2>
            <p class="mt-1 max-w-prose text-sm text-ink-2">{{ __('stocks.risk.plan.text') }}</p>
            <div class="mt-4 grid grid-cols-1 gap-8 lg:grid-cols-[20rem_minmax(0,1fr)]">
                <form method="POST" action="{{ route('stocks.risk.run') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="kind" value="{{ TryStockRiskForm::RISK }}">
                    <x-ui.field name="entry" :label="__('stocks.risk.fields.entry')" :value="$plain($risk['entry'] ?? null)" inputmode="decimal" maxlength="20" autocomplete="off" required />
                    <x-ui.field name="stop" :label="__('stocks.risk.fields.stop')" :value="$plain($risk['stop'] ?? null)" inputmode="decimal" maxlength="20" autocomplete="off" required :hint="__('stocks.risk.plan.stopHint')" />
                    <x-ui.field name="goal" :label="__('stocks.risk.fields.goal').' '.__('portfolio.form.optional')" :value="$plain($risk['target'] ?? null)" inputmode="decimal" maxlength="20" autocomplete="off" />
                    <x-ui.field name="quantity" :label="__('stocks.risk.fields.quantity')" :value="$plain($risk['quantity'] ?? null)" inputmode="decimal" maxlength="20" autocomplete="off" required />
                    <x-ui.button>{{ __('stocks.risk.submit') }}</x-ui.button>
                </form>
                @if ($risk !== null)
                    @php($r = TradeRisk::plan(...$risk))
                    <div class="min-w-0">
                        <dl class="figures divide-y divide-rule rounded-[4px] border border-rule bg-sheet">
                            <div class="flex items-baseline justify-between gap-3 px-4 py-3">
                                <dt class="text-sm text-ink-2">{{ __('stocks.risk.plan.cost') }}</dt>
                                <dd class="text-right font-semibold text-ink">{{ $money($r['cost']) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 px-4 py-3">
                                <dt class="text-sm text-ink-2">{{ __('stocks.risk.plan.loss') }}</dt>
                                <dd class="text-right font-semibold text-danger">{{ $money($r['loss']) }} <span class="ml-1 text-sm font-normal">{{ $percent(-$r['loss_points']) }}</span></dd>
                            </div>
                            @if ($r['gain'] !== null)
                                <div class="flex items-baseline justify-between gap-3 px-4 py-3">
                                    <dt class="text-sm text-ink-2">{{ __('stocks.risk.plan.gain') }}</dt>
                                    <dd class="text-right font-semibold text-income">{{ $money($r['gain']) }} <span class="ml-1 text-sm font-normal">{{ $percent($r['gain_points']) }}</span></dd>
                                </div>
                            @endif
                        </dl>
                        @if ($r['reward'] !== null)
                            <p class="figures mt-3 max-w-prose text-sm text-ink-2">{{ __('stocks.risk.plan.reward', ['reward' => AssetText::decimal($r['reward'], $locale)]) }}</p>
                        @endif
                        <p class="mt-3 max-w-prose text-xs text-ink-3">{{ __('stocks.risk.plan.limits') }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section id="{{ TryStockRiskForm::LEVERAGE }}" aria-labelledby="kaldirac-baslik" class="scroll-mt-20">
            <h2 id="kaldirac-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('stocks.risk.leverage.title') }}</h2>
            <p class="mt-1 max-w-prose text-sm text-ink-2">{{ __('stocks.risk.leverage.text') }}</p>
            <div class="mt-4 grid grid-cols-1 gap-8 lg:grid-cols-[20rem_minmax(0,1fr)]">
                <form method="POST" action="{{ route('stocks.risk.run') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="kind" value="{{ TryStockRiskForm::LEVERAGE }}">
                    <x-ui.field name="own" :label="__('stocks.risk.fields.own')" :value="$leverage === null || $masked ? null : MoneyInput::value($leverage['own'])" inputmode="decimal" maxlength="20" autocomplete="off" required />
                    <x-ui.field name="credit" :label="__('stocks.risk.fields.credit')" :value="$leverage === null || $masked ? null : MoneyInput::value($leverage['credit'])" inputmode="decimal" maxlength="20" autocomplete="off" required :hint="__('stocks.risk.leverage.creditHint')" />
                    <x-ui.button>{{ __('stocks.risk.submit') }}</x-ui.button>
                </form>
                @if ($leverage !== null)
                    @php($l = TradeRisk::leverage(...$leverage))
                    <div class="min-w-0">
                        <p class="figures max-w-prose text-ink">{{ __('stocks.risk.leverage.result', ['total' => $money($l['total']), 'times' => AssetText::decimal($l['times'], $locale), 'drop' => $percent($l['wipeout'], false)]) }}</p>
                        <div class="mt-3 rounded-[4px] border border-rule bg-sheet px-4 py-2">
                            <table class="figures w-full text-xs sm:text-sm">
                                <caption class="sr-only">{{ __('stocks.risk.leverage.caption') }}</caption>
                                <thead>
                                    <tr class="text-left text-xs text-ink-3">
                                        <th scope="col" class="py-1.5 font-medium">{{ __('stocks.risk.leverage.change') }}</th>
                                        <th scope="col" class="py-1.5 pl-2 text-right font-medium">{{ __('stocks.risk.leverage.left') }}</th>
                                        <th scope="col" class="py-1.5 pl-2 text-right font-medium">{{ __('stocks.risk.leverage.yours') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rule">
                                    @foreach ($l['rows'] as $row)
                                        <tr>
                                            <th scope="row" class="py-1.5 text-left font-normal text-ink-2">{{ $percent($row['change'] * 10) }}</th>
                                            <td class="py-1.5 pl-2 text-right text-ink">{{ $money($row['left']) }}</td>
                                            <td class="py-1.5 pl-2 text-right font-semibold {{ $tone($row['points']) }}">{{ $percent($row['points']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($l['rows'][0]['left'] < 0)
                            <p class="mt-3 max-w-prose text-sm text-danger">{{ __('stocks.risk.leverage.debt') }}</p>
                        @endif
                        <p class="mt-3 max-w-prose text-xs text-ink-3">{{ __('stocks.risk.leverage.limits') }}</p>
                    </div>
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>

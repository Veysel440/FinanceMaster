{{--
    Abonelikler ve faturalar: süren gider kurallarının aylık ve yıllık yükü (para
    birimi başına), zam uyarısı ve fiyat geçmişi. Kurallar "Düzenli" sayfasında düzenlenir.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m, string $c) => MoneyFormatter::format($m, $c, $locale, $masked);
    $date = fn ($d, string $f = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($f);
    $title = fn ($rule) => $rule->description ?: ($rule->category->name ?? '—');
    $raised = array_filter($items, fn ($i) => $i['raised'] !== null);
@endphp
<x-layouts.app :title="__('subscriptions.title')">
    <x-ui.page-header :title="__('subscriptions.title')" :note="__('subscriptions.note')">
        <x-slot:action><x-ui.button variant="quiet" :href="route('recurring.index')">{{ __('subscriptions.manage') }}</x-ui.button></x-slot:action>
    </x-ui.page-header>

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    @if ($waiting > 0)
        <p class="mb-6 text-sm"><a href="{{ route('recurring.index') }}#bekleyenler" class="font-medium text-accent underline underline-offset-2">{{ trans_choice('web.recurring.waiting', $waiting, ['count' => $waiting]) }}</a></p>
    @endif

    @if ($items === [])
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('subscriptions.emptyTitle') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('subscriptions.emptyHint') }}</p>
            </div>
        </x-ui.sheet>
    @else
        @foreach ($totals as $currency => $total)
            @if ($total['count'] > 0)
                <section class="mb-8" @if (count($totals) > 1) aria-label="{{ $currency }}" @endif>
                    <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                        @foreach (['monthly', 'yearly'] as $period)
                            <x-ui.stat :label="__('subscriptions.total.'.$period).(count($totals) > 1 ? ' · '.$currency : '')" :value="$money($total[$period], $currency)" />
                        @endforeach
                        <x-ui.stat :label="__('subscriptions.share.title')" :value="$total['income_percent'] === null ? '—' : ($masked ? '•••' : __('subscriptions.share.value', ['percent' => $total['income_percent']]))"
                                   :note="$total['income_percent'] === null ? __('subscriptions.share.unknown') : __('subscriptions.share.hint')" />
                    </dl>
                    @if ($total['unused_yearly'] > 0)
                        <p class="mt-3 text-sm text-ink-2">{{ __('subscriptions.unused', ['amount' => $money($total['unused_yearly'], $currency)]) }}</p>
                    @endif
                    @if (count($total['categories']) > 1)
                        <details class="mt-3 max-w-xl text-sm">
                            <summary class="cursor-pointer text-ink-2 hover:text-ink">{{ __('subscriptions.categories') }}</summary>
                            <ul class="figures mt-2 space-y-1.5">
                                @foreach ($total['categories'] as $c)
                                    <li>
                                        <span class="flex justify-between gap-4"><span class="min-w-0 break-words">{{ $c['name'] }}</span><span class="whitespace-nowrap">{{ $money($c['yearly'], $currency) }}@unless ($masked) · {{ MoneyFormatter::percent($c['percent'], $locale) }}@endunless</span></span>
                                        @unless ($masked)<span class="mt-1 block h-1.5 rounded-full bg-paper-2" aria-hidden="true"><span class="block h-full rounded-full bg-accent" style="width: {{ max($c['percent'], 1) }}%"></span></span>@endunless
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </section>
            @endif
        @endforeach

        @include('subscriptions.partials.notices')

        @if ($cancelling->isNotEmpty())
            <x-ui.sheet :title="__('subscriptions.cancel.title')" id="iptaller" class="mt-8">
                <p class="px-4 pt-3 text-xs text-ink-3">{{ __('subscriptions.cancel.hint') }}</p>
                <ul class="divide-y divide-rule">
                    @foreach ($cancelling as $rule)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div class="min-w-0 flex-1 basis-56">
                                <p class="font-medium break-words text-ink">{{ $title($rule) }}</p>
                                <p class="text-sm text-ink-2">{{ __('recurring.list.cancelBy', ['date' => $date($rule->cancel_by)]) }} · {{ __('subscriptions.cancel.next', ['amount' => $money($rule->amount->minor, $rule->currency), 'date' => $date($rule->next_run_on, 'j M Y')]) }}</p>
                            </div>
                            <form method="POST" action="{{ route('subscriptions.cancel', $rule->id) }}">
                                @csrf
                                <x-ui.button variant="quiet">{{ __('subscriptions.cancel.done') }}<span class="sr-only">: {{ $title($rule) }}</span></x-ui.button>
                            </form>
                            <a href="{{ route('recurring.index', ['duzenle' => $rule->id]) }}#kural-baslik" class="text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('recurring.list.edit') }}<span class="sr-only">: {{ $title($rule) }}</span></a>
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>
        @endif

        @if ($raised !== [])
            <x-ui.sheet :title="__('subscriptions.raised.title')" id="zamlar" class="mt-8">
                <ul class="divide-y divide-rule">
                    @foreach ($raised as $item)
                        @php($rule = $item['rule'])
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div class="min-w-0 flex-1 basis-56">
                                <p class="font-medium text-ink">{{ $title($rule) }}</p>
                                <p class="text-sm text-ink-2">{{ __('subscriptions.raised.line', ['old' => $money($rule->amount->minor, $rule->currency), 'new' => $money($item['raised']['minor'], $rule->currency), 'date' => $date($item['raised']['date'], 'j M Y')]) }}</p>
                                <p class="text-sm text-danger">{{ __('subscriptions.raised.extra', ['amount' => $money($item['raised']['yearly_extra'], $rule->currency)]) }}</p>
                            </div>
                            <form method="POST" action="{{ route('subscriptions.price', $rule->id) }}">
                                @csrf
                                <x-ui.button variant="quiet">{{ __('subscriptions.raised.apply') }}<span class="sr-only">: {{ $title($rule) }}</span></x-ui.button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>
        @endif

        <x-ui.sheet :title="__('subscriptions.list')" class="mt-8">
            <ul class="divide-y divide-rule">
                @foreach ($items as $item)
                    @php($rule = $item['rule'])
                    <li @class(['px-4 py-3', 'text-ink-3' => $rule->isPaused()])>
                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                            <div class="min-w-0 flex-1 basis-48">
                                <p class="flex flex-wrap items-baseline gap-2">
                                    <span @class(['font-medium break-words', 'text-ink' => ! $rule->isPaused()])>{{ $title($rule) }}</span>
                                    @if ($rule->isPaused())<x-ui.tag>{{ __($rule->detail?->cancelled_on ? 'subscriptions.cancelled.tag' : 'recurring.list.paused') }}</x-ui.tag>@endif
                                    @if ($rule->detail?->usage)<x-ui.tag>{{ __('subscriptions.detail.usages.'.$rule->detail->usage) }}</x-ui.tag>@endif
                                    @if ($rule->amount_varies)<x-ui.tag>{{ __('subscriptions.bill') }}</x-ui.tag>@endif
                                </p>
                                <p class="text-xs text-ink-3">
                                    {{ trans_choice('recurring.frequency.'.$rule->frequency, $rule->interval, ['interval' => $rule->interval]) }} · {{ $rule->account->name ?? '—' }}
                                    @unless ($rule->isPaused()) · {{ __('recurring.list.next', ['date' => $date($rule->next_run_on)]) }}@endunless
                                </p>
                            </div>
                            <p class="figures text-right text-sm">
                                <span class="font-semibold">@if ($rule->amount_varies)<span class="text-xs font-normal text-ink-3">{{ __('recurring.suggestions.approx') }} </span>@endif{{ $money($rule->amount->minor, $rule->currency) }}</span>
                                <span class="block text-xs text-ink-3">{{ __('subscriptions.perYear', ['amount' => $money($item['yearly'], $rule->currency)]) }}</span>
                            </p>
                        </div>
                        @if (count($item['prices']) > 1)
                            <details class="mt-1">
                                <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('subscriptions.history') }}<span class="sr-only">: {{ $title($rule) }}</span></summary>
                                <ul class="figures mt-1 max-w-xs text-sm">
                                    @foreach ($item['prices'] as $i => $price)
                                        @php($step = isset($item['prices'][$i + 1]) ? $price['minor'] - $item['prices'][$i + 1]['minor'] : 0)
                                        <li class="flex justify-between gap-4 py-0.5"><span class="text-ink-3">{{ $date($price['date'], 'j M Y') }}</span><span class="text-right">{{ $money($price['minor'], $rule->currency) }}@if ($step !== 0)<span class="block text-xs text-ink-3">{{ __($step > 0 ? 'subscriptions.priceUp' : 'subscriptions.priceDown', ['amount' => $money(abs($step), $rule->currency)]) }}</span>@endif</span></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        @unless ($rule->isPaused())
                            @include('subscriptions.partials.detail-form')
                        @endunless
                    </li>
                @endforeach
            </ul>
        </x-ui.sheet>
        <p class="mt-4 text-xs text-ink-3">{{ __('subscriptions.noProvider') }}</p>
    @endif
</x-layouts.app>

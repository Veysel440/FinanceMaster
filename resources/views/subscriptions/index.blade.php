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
        <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ($totals as $currency => $total)
                @foreach (['monthly', 'yearly'] as $period)
                    <div class="rounded-[4px] border border-rule bg-sheet p-4">
                        <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('subscriptions.total.'.$period) }}@if (count($totals) > 1) · {{ $currency }}@endif</dt>
                        <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($total[$period], $currency) }}</dd>
                    </div>
                @endforeach
            @endforeach
        </dl>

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
                            <form method="POST" action="{{ route('recurring.pause', $rule->id) }}">
                                @csrf
                                <input type="hidden" name="paused" value="1">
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
                                    @if ($rule->isPaused())<x-ui.tag>{{ __('recurring.list.paused') }}</x-ui.tag>@endif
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
                                    @foreach ($item['prices'] as $price)
                                        <li class="flex justify-between gap-4 py-0.5"><span class="text-ink-3">{{ $date($price['date'], 'j M Y') }}</span><span>{{ $money($price['minor'], $rule->currency) }}</span></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-ui.sheet>
    @endif
</x-layouts.app>

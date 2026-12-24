{{-- Fatura eşleşmeleri, denemeler, yenilemeler ve iptaller (ADR 0063); değişkenler subscriptions/index'ten gelir. --}}
@if ($matches !== [])
    <x-ui.sheet :title="__('subscriptions.match.title')" id="eslesmeler" class="mt-8">
        <p class="px-4 pt-3 text-xs text-ink-3">{{ __('subscriptions.match.hint') }}</p>
        <ul class="divide-y divide-rule">
            @foreach ($matches as $m)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm">
                    <p class="min-w-0 flex-1 basis-56 text-ink">{{ __('subscriptions.match.line', ['date' => $date($m['transaction']->date), 'amount' => $money($m['transaction']->amount->minor, $m['transaction']->currency), 'due' => $date($m['due_on']), 'name' => $title($m['rule'])]) }}</p>
                    <form method="POST" action="{{ route('subscriptions.link', $m['rule']->id) }}">
                        @csrf
                        <input type="hidden" name="due_on" value="{{ $m['due_on'] }}">
                        <input type="hidden" name="transaction_id" value="{{ $m['transaction']->id }}">
                        <x-ui.button variant="quiet">{{ __('subscriptions.match.link') }}<span class="sr-only">: {{ $title($m['rule']) }}</span></x-ui.button>
                    </form>
                </li>
            @endforeach
        </ul>
    </x-ui.sheet>
@endif
@if ($trials !== [])
    <x-ui.sheet :title="__('subscriptions.trials.title')" id="denemeler" class="mt-8">
        <ul class="divide-y divide-rule text-sm">
            @foreach ($trials as $rule)
                <li class="px-4 py-3">
                    <p class="font-medium break-words text-ink">{{ $title($rule) }}</p>
                    <p class="text-ink-2">{{ __('subscriptions.trials.line', ['date' => $date($rule->detail->trial_ends_on), 'amount' => $money($rule->amount->minor, $rule->currency)]) }}</p>
                    @if ($rule->cancel_by === null)<p class="text-xs text-ink-3">{{ __('subscriptions.trials.hint') }} <a href="{{ route('recurring.index', ['duzenle' => $rule->id]) }}#kural-baslik" class="text-accent underline underline-offset-2">{{ __('recurring.list.edit') }}<span class="sr-only">: {{ $title($rule) }}</span></a></p>@endif
                </li>
            @endforeach
        </ul>
    </x-ui.sheet>
@endif
@if ($renewals !== [])
    <x-ui.sheet :title="__('subscriptions.renewals.title')" id="yenilemeler" class="mt-8">
        <ul class="figures divide-y divide-rule text-sm">
            @foreach ($renewals as $r)
                <li class="flex justify-between gap-4 px-4 py-2"><span class="min-w-0 break-words"><span class="text-ink-3">{{ $date($r['date'], 'j M') }}</span> {{ $title($r['rule']) }}</span><span class="whitespace-nowrap">@if ($r['rule']->amount_varies)<span class="text-xs text-ink-3">{{ __('recurring.suggestions.approx') }} </span>@endif{{ $money($r['rule']->amount->minor, $r['rule']->currency) }}</span></li>
            @endforeach
        </ul>
    </x-ui.sheet>
@endif
@if ($cancelled !== [])
    <x-ui.sheet :title="__('subscriptions.cancelled.title')" id="iptal-edilenler" class="mt-8">
        <ul class="divide-y divide-rule text-sm">
            @foreach ($cancelled as $c)
                @php($rule = $c['rule'])
                <li class="flex flex-wrap items-start gap-x-4 gap-y-2 px-4 py-3">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="font-medium break-words text-ink">{{ $title($rule) }}</p>
                        <p class="text-ink-2">{{ __('subscriptions.cancelled.on', ['date' => $date($c['detail']->cancelled_on)]) }}</p>
                        <p class="figures text-ink-2">{{ __('subscriptions.cancelled.realised', ['amount' => $money($c['realised'], $rule->currency)]) }} · {{ __('subscriptions.cancelled.expected', ['amount' => $money($c['yearly'], $rule->currency)]) }}</p>
                        @foreach ($c['charges'] as $charge)
                            <p class="text-danger">{{ __('subscriptions.cancelled.charge', ['date' => $date($charge['date']), 'amount' => $money($charge['minor'], $rule->currency)]) }}</p>
                        @endforeach
                    </div>
                    <form method="POST" action="{{ route('subscriptions.restart', $rule->id) }}">
                        @csrf
                        <x-ui.button variant="quiet">{{ __('subscriptions.cancelled.restart') }}<span class="sr-only">: {{ $title($rule) }}</span></x-ui.button>
                    </form>
                </li>
            @endforeach
        </ul>
    </x-ui.sheet>
@endif

{{-- Bir aboneliğin işaretleri ve başka fiyatla karşılaştırması (ADR 0063). Gizlilik modunda tutar alanı yoktur; kayıtlı fiyat değişmez. --}}
@use('App\Models\SubscriptionDetail')
@use('App\View\MoneyInput')
@php
    $d = $rule->detail;
    $bag = 'abonelik-'.$rule->id;
    $failed = $errors->getBag($bag)->any();
    $keep = fn (string $field, $saved) => old('_form') === $bag ? \App\View\OldInput::text($field, $saved) : (string) $saved;
    $other = $d?->alternativeYearly();
@endphp
<p class="mt-1 text-xs text-ink-3">
    {{ __('subscriptions.detail.ifClosed', ['amount' => $money($item['yearly'], $rule->currency)]) }}
    <a href="{{ route('scenarios.index', ['sablon' => 'cancel_subscription', 'kural' => $rule->id]) }}#yeni-senaryo-baslik" class="text-accent underline underline-offset-2">{{ __('subscriptions.detail.try') }}<span class="sr-only">: {{ $title($rule) }}</span></a>
    @if ($d?->restarted_on) · {{ __('subscriptions.cancelled.again', ['date' => $date($d->restarted_on)]) }}@endif
</p>
@if ($other !== null)
    <p class="mt-0.5 text-xs text-ink-2">{{ $other === $item['yearly'] ? __('subscriptions.detail.same') : __($other < $item['yearly'] ? 'subscriptions.detail.cheaper' : 'subscriptions.detail.dearer', ['amount' => $money(abs($item['yearly'] - $other), $rule->currency)]) }}</p>
@endif
<details class="mt-1" @if ($failed) open @endif>
    <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('subscriptions.detail.title') }}<span class="sr-only">: {{ $title($rule) }}</span></summary>
    <form method="POST" action="{{ route('subscriptions.detail', $rule->id) }}" class="mt-2 grid max-w-xl grid-cols-1 gap-3 sm:grid-cols-2">
        @csrf
        @method('PUT')
        <input type="hidden" name="_form" value="{{ $bag }}">
        @foreach (['usage' => SubscriptionDetail::USAGES, 'importance' => SubscriptionDetail::IMPORTANCES] as $field => $options)
            <x-ui.select :name="$field" :id="$field.'-'.$rule->id" :bag="$bag" :label="__('subscriptions.detail.'.$field)">
                <option value="">{{ __('subscriptions.detail.none') }}</option>
                @foreach ($options as $o)
                    <option value="{{ $o }}" @selected($keep($field, $d?->{$field}) === $o)>{{ __('subscriptions.detail.'.$field.'s.'.$o) }}</option>
                @endforeach
            </x-ui.select>
        @endforeach
        <x-ui.field name="trial_ends_on" :id="'trial-'.$rule->id" :bag="$bag" type="date" :label="__('subscriptions.detail.trial')" :value="$d?->trial_ends_on?->toDateString()" :form="$bag" />
        @unless ($masked)
            <x-ui.field name="alternative_amount" :id="'alternative-'.$rule->id" :bag="$bag" :label="__('subscriptions.detail.alternative')" :value="$d?->alternative_minor === null ? '' : MoneyInput::value($d->alternative_minor)" :form="$bag" inputmode="decimal" autocomplete="off" :hint="__('subscriptions.detail.alternativeHint', ['currency' => $rule->currency])" />
            <x-ui.select name="alternative_period" :id="'period-'.$rule->id" :bag="$bag" :label="__('subscriptions.detail.period')">
                @foreach (SubscriptionDetail::PERIODS as $o)
                    <option value="{{ $o }}" @selected($keep('alternative_period', $d?->alternative_period ?? 'yearly') === $o)>{{ __('subscriptions.detail.periods.'.$o) }}</option>
                @endforeach
            </x-ui.select>
        @endunless
        <div class="self-end"><x-ui.button variant="quiet">{{ __('subscriptions.detail.save') }}</x-ui.button></div>
    </form>
</details>

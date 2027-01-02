{{-- Maaşın düzenli gelire bağı (ADR 0101). Tutar yalnızca buradaki düğmeyle değişir; gizlilik modunda düğme görünmez. --}}
@use('App\Domain\Money\Currency')
@use('App\Domain\Money\Money')
@use('App\Services\Salary\SalaryNets')
@php
    $name = fn ($rule) => $rule->description ?: $rule->category?->name;
    $errorsHere = $errors->getBag('link');
@endphp
<x-ui.sheet :title="__('salary.link.title')" id="duzenli-gelir" class="scroll-mt-4">
    <div class="space-y-3 p-4 text-sm text-ink-2">
        @if ($errorsHere->has('amount') || $errorsHere->has('on'))
            <x-ui.alert tone="danger">{{ $errorsHere->first('amount') ?: $errorsHere->first('on') }}</x-ui.alert>
        @endif
        @if ($link !== null)
            @php
                $rule = $link->rule;
                $day = $next?->locale($locale)->translatedFormat('j F Y');
            @endphp
            <p><span class="font-semibold text-ink">{{ $name($rule) }}</span> · {{ __($link->previous_month ? 'salary.link.previous' : 'salary.link.same') }}</p>
            <p class="figures">
                @if ($next === null)
                    {{ __('salary.link.paused') }}
                @elseif (! SalaryNets::fits($rule))
                    {{ __('salary.link.unfit') }}
                @elseif ($nextNet === null)
                    {{ __('salary.link.unknown', ['date' => $day]) }}
                @elseif ($nextNet === 0)
                    {{ __('salary.link.stopped', ['date' => $day]) }}
                @elseif ($newNet === null)
                    {{ __('salary.link.current', ['date' => $day, 'amount' => $money($rule->amount->minor)]) }}
                @else
                    {{ __('salary.link.next', ['date' => $day, 'old' => $money($rule->amount->minor), 'new' => $money($newNet)]) }}
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @if ($newNet > 0 && ! $masked)
                    <form method="POST" action="{{ route('salary.apply') }}">
                        @csrf
                        <input type="hidden" name="on" value="{{ $next->toDateString() }}">
                        <input type="hidden" name="amount" value="{{ Money::ofMinor($newNet, Currency::TRY)->toDecimal() }}">
                        <x-ui.button>{{ __('salary.link.apply', ['amount' => $money($newNet)]) }}</x-ui.button>
                    </form>
                @endif
                <form method="POST" action="{{ route('salary.unlink') }}" x-data="confirmSubmit" data-confirm="{{ __('salary.link.unlinkConfirm') }}" x-on:submit="check">
                    @csrf @method('DELETE')
                    <x-ui.button variant="link">{{ __('salary.link.unlink') }}</x-ui.button>
                </form>
            </div>
            <p class="text-xs text-ink-3">{{ __('salary.link.reminder') }}</p>
        @elseif ($candidates->isEmpty())
            <p>{{ __('salary.link.none') }} <a href="{{ route('recurring.index') }}" class="font-medium text-accent underline underline-offset-2">{{ __('salary.link.add') }}</a></p>
        @else
            <p>{{ __('salary.link.why') }}</p>
            <form method="POST" action="{{ route('salary.link') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-ui.select name="recurring_rule_id" :label="__('salary.link.rule')" bag="link">
                    @foreach ($candidates as $rule)
                        <option value="{{ $rule->id }}" @selected(old('recurring_rule_id') === (string) $rule->id)>{{ __('salary.link.name', ['name' => $name($rule), 'amount' => $money($rule->amount->minor)]) }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="previous_month" :label="__('salary.link.month')" :hint="__('salary.link.monthHint')" bag="link">
                    @foreach (__('salary.link.months') as $value => $label)
                        <option value="{{ $value }}" @selected(old('previous_month') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.button>{{ __('salary.link.save') }}</x-ui.button>
            </form>
        @endif
    </div>
</x-ui.sheet>

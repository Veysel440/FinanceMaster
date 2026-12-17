{{-- Senaryo değişikliği formu; değişkenler scenarios/show sayfasından gelir. Seçili türün kullanmadığı alanlar sayfa açılırken de gizlidir. --}}
@use('App\Http\Requests\Web\SaveScenarioChangeForm')
@use('App\Services\Planning\Scenarios\ChangeKind')
@use('App\View\MoneyInput')
@php
    $shown = $fields(ChangeKind::tryFrom(is_string($selected) ? $selected : '') ?? $kind);
@endphp
<form method="POST" action="{{ $editing ? route('scenarios.changes.update', [$scenario->id, $editing->id]) : route('scenarios.changes.store', $scenario->id) }}" class="space-y-4" aria-labelledby="degisiklik-baslik" x-data="scenarioForm">
    @csrf
    @if ($editing)
        @method('PUT')
    @else
        <x-form-once />
    @endif
    <h2 id="degisiklik-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $editing ? __('scenarios.change.editTitle') : __('scenarios.change.createTitle') }}</h2>
    <x-ui.select name="kind" :label="__('scenarios.change.kind')" x-ref="kind" x-on:change="sync">
        @foreach (ChangeKind::cases() as $k)
            <option value="{{ $k->value }}" data-fields="{{ $fields($k) }}" @selected($selected === $k->value)>{{ __('scenarios.change.kinds.'.$k->value) }}</option>
        @endforeach
    </x-ui.select>
    <div x-show="hasRule" @unless (str_contains($shown, 'rule')) x-cloak @endunless>
        <x-ui.select name="recurring_rule_id" :label="__('scenarios.change.rule')" :hint="$rules->isEmpty() ? __('scenarios.change.ruleNone') : null">
            <option value="">{{ __('scenarios.change.rulePlaceholder') }}</option>
            @foreach ($rules as $rule)
                <option value="{{ $rule->id }}" @selected(\App\View\OldInput::text('recurring_rule_id', $editing?->recurring_rule_id) === (string) $rule->id)>{{ $ruleName($rule) }} · {{ $money($rule->amount->minor) }}</option>
            @endforeach
        </x-ui.select>
    </div>
    <div x-show="hasAmount" @unless (str_contains($shown, 'amount')) x-cloak @endunless>
        <x-ui.field name="amount" :label="__('web.transactions.amount')" :value="$editing?->amount_minor !== null ? MoneyInput::value($editing->amount_minor) : null" inputmode="decimal" autocomplete="off" :hint="__('scenarios.change.amountHint', ['currency' => $cur])" />
    </div>
    <div x-show="hasPercent" @unless (str_contains($shown, 'percent')) x-cloak @endunless class="space-y-4">
        <fieldset>
            <legend class="text-sm font-medium text-ink-2">{{ __('scenarios.change.direction') }}</legend>
            <div class="mt-1 inline-flex rounded-[3px] border border-rule-strong p-0.5">
                @foreach (['up', 'down'] as $option)
                    <label class="cursor-pointer rounded-[2px] px-4 py-1.5 text-sm text-ink-2 has-checked:bg-ink has-checked:text-paper has-focus-visible:outline-2 has-focus-visible:outline-accent">
                        <input type="radio" name="direction" value="{{ $option }}" class="sr-only" @checked($direction === $option)>
                        {{ __('scenarios.change.'.$option) }}
                    </label>
                @endforeach
            </div>
            @error('direction')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
        </fieldset>
        <x-ui.field name="percent" type="number" :label="__('scenarios.change.percent')" :value="$editing?->percent !== null ? abs($editing->percent) : null" min="1" :max="SaveScenarioChangeForm::MAX_INCREASE" inputmode="numeric" />
    </div>
    <x-ui.field name="starts_on" type="date" :label="__('scenarios.change.startsOn')" :value="($editing?->starts_on ?? $today)->toDateString()" required
        :min="$earliest->toDateString()" :max="$today->addMonthsNoOverflow(SaveScenarioChangeForm::MAX_MONTHS_AHEAD)->toDateString()" />
    <div x-show="hasMonths" @unless (str_contains($shown, 'months')) x-cloak @endunless>
        <x-ui.field name="months" type="number" :label="__('scenarios.change.months')" :value="$editing?->months" min="1" max="120" inputmode="numeric" :hint="__('scenarios.change.monthsHint')" />
    </div>
    <x-ui.field name="label" :label="__('scenarios.change.labelOptional')" :value="$editing?->label" maxlength="120" autocomplete="off" :placeholder="__('scenarios.change.labelPlaceholder')" />
    <div class="flex items-center gap-3">
        <x-ui.button>{{ $editing ? __('scenarios.change.save') : __('scenarios.change.submit') }}</x-ui.button>
        @if ($editing)
            <x-ui.button variant="link" :href="route('scenarios.show', $scenario->id)">{{ __('scenarios.change.cancel') }}</x-ui.button>
        @endif
    </div>
</form>

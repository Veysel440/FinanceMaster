{{-- Gerçek giderler ve ekleme formu (ADR 0092). $payment: işlem formundan gelindiyse gider yazılacak işlem. --}}
@use('App\Http\Requests\Web\SaveRentExpenseForm')
@use('App\Models\RentalHomeExpense')
@use('App\View\MoneyInput')
@php
    $bag = SaveRentExpenseForm::BAG;
    $sent = old('_form') === $bag;
    $kind = $sent ? OldInput::text('kind') : '';
    $homeId = $sent ? OldInput::text('home') : '';
    $paymentId = $sent ? OldInput::text('transaction_id') : (string) $payment?->id;
@endphp
<x-ui.sheet id="gider-ekle" :title="__('rentTax.expenses.title')">
    <div class="space-y-4 p-4">
        <p class="text-sm text-ink-2">{{ __('rentTax.expenses.note') }}</p>
        @if ($report['expenses']->isNotEmpty())
            <ul class="divide-y divide-rule border-y border-rule text-sm">
                @foreach ($report['expenses'] as $e)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                        <div class="min-w-0">
                            <p class="break-words text-ink">{{ __('rentTax.expenses.kinds.'.$e->kind) }}@if ($e->note) · {{ $e->note }}@endif</p>
                            <p class="figures text-ink-3">{{ $e->spent_on->locale($locale)->translatedFormat('j F Y') }} · {{ $e->home->name }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="figures text-ink">{{ $money($e->amount_minor) }}</span>
                            <form method="POST" action="{{ route('rent-tax.expenses.destroy', $e->id) }}" x-data="confirmSubmit" data-confirm="{{ __('rentTax.expenses.confirmDelete') }}" x-on:submit="check">
                                @csrf @method('DELETE')
                                <input type="hidden" name="year" value="{{ $year }}">
                                <x-ui.button variant="danger">{{ __('rentTax.home.delete') }}<span class="sr-only">: {{ __('rentTax.expenses.kinds.'.$e->kind) }}</span></x-ui.button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="figures flex justify-between gap-4 text-sm font-medium text-ink"><span>{{ __('rentTax.expenses.total') }}</span><span>{{ $money($report['actual']) }}</span></p>
        @endif

        <details @if ($payment || $errors->getBag($bag)->any()) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-ink-2 hover:text-ink">{{ __('rentTax.expenses.add') }}</summary>
            <form method="POST" action="{{ route('rent-tax.expenses.store') }}" class="mt-4 space-y-4">
                @csrf
                <x-form-once />
                <input type="hidden" name="_form" value="{{ $bag }}">
                <input type="hidden" name="year" value="{{ $year }}">
                @if ($paymentId !== '')
                    <input type="hidden" name="transaction_id" value="{{ $paymentId }}">
                    <p class="text-sm text-ink-2">{{ __('rentTax.expenses.fromTransaction') }}</p>
                @endif
                @foreach (['year', 'transaction_id'] as $hidden)
                    @if ($errors->getBag($bag)->has($hidden))
                        <p class="text-sm text-danger" role="alert">{{ $errors->getBag($bag)->first($hidden) }}</p>
                    @endif
                @endforeach
                <x-ui.select name="home" id="gider-ev" :bag="$bag" :label="__('rentTax.expenses.fields.home')" required>
                    @foreach ($report['homes'] as $item)
                        <option value="{{ $item['home']->id }}" @selected($homeId === (string) $item['home']->id)>{{ $item['home']->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="kind" id="gider-tur" :bag="$bag" :label="__('rentTax.expenses.fields.kind')" :hint="__('rentTax.expenses.kindHint')" required>
                    <option value="">{{ __('rentTax.answers.choose') }}</option>
                    @foreach (RentalHomeExpense::KINDS as $value)
                        <option value="{{ $value }}" @selected($kind === $value)>{{ __('rentTax.expenses.kinds.'.$value) }}</option>
                    @endforeach
                </x-ui.select>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-ui.field name="spent_on" id="gider-gun" type="date" :bag="$bag" :form="$bag" :label="__('rentTax.expenses.fields.spent_on')" :value="$payment?->date->toDateString()" :min="$year.'-01-01'" :max="min($year.'-12-31', $today->toDateString())" required />
                    <x-ui.field name="amount" id="gider-tutar" :bag="$bag" :form="$bag" :label="__('rentTax.expenses.fields.amount')" :value="$payment === null || $masked ? null : MoneyInput::value(SaveRentExpenseForm::remaining($payment))" inputmode="decimal" autocomplete="off" required />
                </div>
                <x-ui.field name="note" id="gider-not" :bag="$bag" :form="$bag" :label="__('rentTax.expenses.fields.note')" :value="$payment === null ? null : mb_substr((string) $payment->description, 0, 120)" maxlength="120" />
                <p class="text-xs text-ink-3">{{ __('rentTax.expenses.hint') }}</p>
                <x-ui.button>{{ __('rentTax.form.add') }}</x-ui.button>
            </form>
        </details>
    </div>
</x-ui.sheet>

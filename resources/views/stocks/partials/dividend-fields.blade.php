{{-- Temettü formu (ADR 0081): kayıtlı gelir seçilirse yeni kayıt yazılmaz, para iki kez girmez. --}}
@use('App\Http\Requests\Web\SaveDividendForm')
@use('App\View\OldInput')
@php
    $chosen = OldInput::text('income_transaction_id', null);
    $account = OldInput::text('account_id', $accounts->count() === 1 ? $accounts->first()->id : null);
@endphp
<form method="POST" action="{{ route('stocks.dividends.store', $stock->id) }}" class="space-y-4">
    @csrf
    <x-form-once />
    <p class="text-sm text-ink-2">{{ __('stocks.dividend.text') }}</p>
    @if ($incomes->isNotEmpty())
        <x-ui.select name="income_transaction_id" :label="__('stocks.dividend.income')" :hint="__('stocks.dividend.incomeHint')">
            <option value="">{{ __('stocks.dividend.incomeNone') }}</option>
            @foreach ($incomes as $income)
                <option value="{{ $income->id }}" @selected($chosen === (string) $income->id)>{{ $date($income->date) }} · {{ $money($income->amount->minor) }} · {{ $income->description ?: $income->category?->name }}</option>
            @endforeach
        </x-ui.select>
    @endif
    <x-ui.field name="amount" :label="__('stocks.dividend.amount')" inputmode="decimal" maxlength="20" autocomplete="off" :required="$incomes->isEmpty()" :hint="__('stocks.dividend.amountHint')" />
    <x-ui.field name="date" type="date" :label="__('stocks.dividend.date')" :value="$today->toDateString()" :min="SaveDividendForm::EARLIEST" :max="$today->toDateString()" :hint="__('stocks.dividend.dateHint')" />
    <x-ui.select name="account_id" :label="__('portfolio.form.account')">
        <option value="">{{ __('stocks.dividend.accountPick') }}</option>
        @foreach ($accounts as $a)
            <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.field name="note" :label="__('portfolio.form.note').' '.__('portfolio.form.optional')" maxlength="120" autocomplete="off" />
    <x-ui.button>{{ __('portfolio.form.submit') }}</x-ui.button>
</form>

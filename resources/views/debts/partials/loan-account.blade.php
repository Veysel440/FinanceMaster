{{-- Kredinin hesabı ve faiz kategorisi; ekleme ve düzenleme ortak kullanır. --}}
@use('App\View\OldInput')
@php
    $paying = OldInput::text('account_id', $loan?->account_id);
    $chosen = OldInput::text('category_id', $loan?->category_id);
    $interest = __('debts.loan.interestCategory');
@endphp
<x-ui.select name="account_id" :label="__('debts.loan.account')" required>
    @foreach ($accounts as $a)
        <option value="{{ $a->id }}" @selected($paying === (string) $a->id)>{{ $a->name }} · {{ $a->currency }}</option>
    @endforeach
</x-ui.select>
<x-ui.select name="category_id" :label="__('debts.loan.category')">
    <option value="">{{ __('debts.loan.newCategory', ['name' => $interest]) }}</option>
    @foreach ($categories as $c)
        @continue ($c->name === $interest && $chosen !== (string) $c->id)
        <option value="{{ $c->id }}" @selected($chosen === (string) $c->id)>{{ $c->name }}</option>
    @endforeach
</x-ui.select>

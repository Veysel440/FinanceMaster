{{-- Paranın çıktığı ya da döndüğü hesap (ADR 0096); boş bırakılırsa hiçbir bakiye değişmez. --}}
@use('App\View\OldInput')
@php($account = OldInput::text('account_id', (string) $linked))
<x-ui.select name="account_id" :label="__('deposit.account.'.$key)" :hint="__('deposit.account.'.$key.'Hint')">
    <option value="">{{ __('deposit.account.none') }}</option>
    @foreach ($accounts as $a)
        <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }} ({{ $a->currency }})</option>
    @endforeach
</x-ui.select>

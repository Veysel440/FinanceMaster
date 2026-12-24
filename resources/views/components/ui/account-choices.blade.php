{{-- Plana giren hesaplar: onay kutuları. --}}
@props(['accounts', 'selected', 'label', 'hint'])
@php($checked = array_map(intval(...), old('_token') === null ? $selected : array_filter((array) old('account_ids', []), is_scalar(...))))
<fieldset>
    <legend class="text-sm font-medium text-ink-2">{{ $label }}</legend>
    <div class="mt-1 space-y-1">
        @foreach ($accounts as $account)
            <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="account_ids[]" value="{{ $account->id }}" @checked(in_array($account->id, $checked, true)) class="size-4 accent-accent">{{ $account->name }}</label>
        @endforeach
    </div>
    <p class="mt-1 text-xs text-ink-3">{{ $hint }}</p>
    @error('account_ids.*')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
</fieldset>

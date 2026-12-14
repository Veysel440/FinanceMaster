{{-- Etiketli açılır liste; seçenekler slot olarak verilir. Hata alanın altında, aria-describedby ile bağlı. --}}
@props(['name', 'label', 'hint' => null, 'bag' => 'default'])
@php
    $id = $attributes->get('id', 'alan-'.str_replace(['[', ']', '.'], '-', $name));
    $error = $errors->getBag($bag)->first($name);
    $describedBy = trim(($hint ? $id.'-ipucu ' : '').($error ? $id.'-hata' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink-2">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}"
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except('id')->class([
            'mt-1 block w-full rounded-[3px] border bg-sheet px-3 py-2 text-ink transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-60',
            'border-danger' => $error,
            'border-rule-strong' => ! $error,
        ]) }}>
        {{ $slot }}
    </select>
    @if ($hint)
        <p id="{{ $id }}-ipucu" class="mt-1 text-xs text-ink-3">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-hata" class="mt-1 text-sm text-danger">{{ $error }}</p>
    @endif
</div>

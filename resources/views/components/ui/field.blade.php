{{-- Etiketli form alanı; doğrulama hatası alanın altında ve aria-describedby ile bağlı. --}}
{{--
    bag: hata çantası (aynı sayfada aynı adlı alan taşıyan iki form için).
    form: verilirse eski girdi yalnızca o form gönderildiyse (_form) geri basılır.
--}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'bag' => 'default', 'form' => null])
@php
    $id = $attributes->get('id', 'alan-'.str_replace(['[', ']', '.'], '-', $name));
    $error = $errors->getBag($bag)->first($name);
    // Alan adına dizi gönderilirse (amount[]=…) eski girdi yok sayılır.
    $shown = $form !== null && old('_form') !== $form ? $value : old($name, $value);
    $shown = is_array($shown) ? $value : $shown;
    $describedBy = trim(($hint ? $id.'-ipucu ' : '').($error ? $id.'-hata' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink-2">{{ $label }}</label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($type !== 'password') value="{{ $shown }}" @endif
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except('id')->class([
            'mt-1 block w-full rounded-[3px] border bg-sheet px-3 py-2 text-ink placeholder:text-ink-3 transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-60',
            'border-danger' => $error,
            'border-rule-strong' => ! $error,
        ]) }}
    >
    @if ($hint)
        <p id="{{ $id }}-ipucu" class="mt-1 text-xs text-ink-3">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-hata" class="mt-1 text-sm text-danger">{{ $error }}</p>
    @endif
</div>

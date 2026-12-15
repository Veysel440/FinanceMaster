@props(['tone' => 'danger'])
@php
    $tones = [
        'danger' => 'border-danger/40 bg-danger-wash',
        'info' => 'border-rule-strong bg-paper-2',
        'good' => 'border-income/40 bg-paper-2',
    ];
@endphp
<p role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class('rounded-[3px] border p-3 text-sm text-ink '.$tones[$tone]) }}>{{ $slot }}</p>

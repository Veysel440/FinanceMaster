@props(['variant' => 'primary', 'type' => 'submit', 'href' => null])
@php
    $variants = [
        'primary' => 'bg-accent text-accent-ink hover:bg-accent-hover px-4 py-2 font-semibold',
        'quiet' => 'border border-rule-strong text-ink hover:border-ink-3 hover:bg-paper-2 px-3 py-2',
        'danger' => 'text-danger hover:bg-danger-wash px-2 py-1',
        'link' => 'text-ink-2 underline decoration-rule-strong hover:text-ink hover:decoration-ink px-1 py-1',
    ];
    $classes = 'inline-flex items-center justify-center gap-1.5 rounded-[3px] text-sm transition-[color,background-color,border-color,scale] duration-150 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-55 '.$variants[$variant];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif

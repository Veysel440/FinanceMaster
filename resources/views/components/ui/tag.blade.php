@props(['tone' => 'plain'])
@php
    $tones = [
        'plain' => 'border-rule-strong text-ink-2',
        'good' => 'border-income/50 text-income',
        'bad' => 'border-danger/50 text-danger',
        'accent' => 'border-accent/60 text-accent',
    ];
@endphp
<span {{ $attributes->class('inline-flex items-center rounded-[2px] border px-1.5 py-px text-[0.7rem] font-semibold tracking-wide uppercase '.$tones[$tone]) }}>{{ $slot }}</span>

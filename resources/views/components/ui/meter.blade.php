{{-- Doluluk çubuğu. label verilirse ekran okuyucuya ölçer olarak okunur; yoksa değer yanında yazılıdır ve süs sayılır. --}}
@props(['percent', 'tone' => 'bg-accent', 'label' => null, 'text' => null, 'role' => 'meter'])
@php($percent = max(0, min(100, $percent)))
<span {{ $attributes->class('reveal relative block h-1.5 rounded-full bg-paper-2 dark:bg-rule') }} @if ($label) role="{{ $role }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ $label }}" @if ($text) aria-valuetext="{{ $text }}" @endif @else aria-hidden="true" @endif><span class="grow-across block h-full rounded-full {{ $tone }}" style="width: {{ $percent }}%"></span>{{ $slot }}</span>

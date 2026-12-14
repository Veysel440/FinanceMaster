{{-- Üç konumlu tema anahtarı; seçim bu tarayıcıda saklanır (Alpine: themeSwitch). --}}
@props(['tone' => 'cloth'])
<div x-data="themeSwitch" role="radiogroup" aria-label="{{ __('common.theme.label') }}" @class([
    'inline-flex rounded-[3px] border p-0.5',
    'border-cloth-ink/20 text-cloth-muted' => $tone === 'cloth',
    'border-rule-strong text-ink-2' => $tone !== 'cloth',
])>
    @foreach (['light' => 'sun', 'dark' => 'moon', 'system' => 'monitor'] as $mode => $icon)
        <button type="button" role="radio" data-mode="{{ $mode }}" x-on:click="choose" x-bind:aria-checked="isChecked" title="{{ __('common.theme.'.$mode) }}"
            class="inline-flex h-7 w-8 items-center justify-center rounded-[2px] transition-colors hover:text-current {{ $tone === 'cloth' ? 'aria-checked:bg-cloth-ink/15 aria-checked:text-cloth-ink' : 'aria-checked:bg-paper-2 aria-checked:text-ink' }}">
            <x-icon :name="$icon" :size="15" />
            <span class="sr-only">{{ __('common.theme.'.$mode) }}</span>
        </button>
    @endforeach
</div>

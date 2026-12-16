<x-layouts.app :title="__('rates.title')">
    <x-ui.page-header :title="__('rates.title')" :note="__('rates.note')" />
    <x-ui.sheet>
        <x-rates.live :rates="$rates" variant="table" />
    </x-ui.sheet>
    <p class="mt-4 max-w-[60ch] text-xs text-ink-3">{{ __('rates.disclaimer') }}</p>
</x-layouts.app>

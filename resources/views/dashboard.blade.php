<x-layouts.app :title="__('common.nav.overview')">
    <x-ui.page-header :title="__('common.nav.overview')" />
    <x-ui.sheet :title="__('common.nav.overview')" class="p-0">
        <p class="px-4 py-6 text-sm text-ink-2">{{ auth()->user()->name }}</p>
    </x-ui.sheet>
</x-layouts.app>

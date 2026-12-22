{{-- Tarayıcı onayı (confirmSubmit) çalışmadıysa geri alınamayan silmenin onay sayfası. --}}
<x-layouts.app :title="__('common.confirmDeletion.title')">
    <div class="max-w-xl">
        <x-ui.page-header :title="__('common.confirmDeletion.title')" />
        <p class="text-ink-2">{{ __('common.confirmDeletion.text') }}</p>
        <form method="POST" action="{{ url()->current() }}" class="mt-6 flex flex-wrap gap-2">
            @csrf
            @method('DELETE')
            <input type="hidden" name="_confirmed" value="1">
            <x-ui.button variant="danger">{{ __('common.confirmDeletion.submit') }}</x-ui.button>
            <x-ui.button variant="quiet" :href="url()->previous(route('dashboard'))">{{ __('common.confirmDeletion.cancel') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>

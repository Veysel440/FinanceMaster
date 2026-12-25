{{-- Bölünme kaydını düzenleme ve silme (ADR 0078). --}}
<x-layouts.app :title="__('stocks.split.edit')">
    <p class="mb-2 text-sm"><a href="{{ route('stocks.show', $stock->id) }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ $stock->code }}</a></p>
    <x-ui.page-header :title="__('stocks.split.edit')" :note="__('portfolio.edit.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="max-w-md space-y-8">
        <form method="POST" action="{{ route('stocks.events.update', $event->id) }}" class="space-y-4">
            @csrf
            @method('PUT')
            @include('stocks.partials.split-fields')
            <x-ui.button>{{ __(session('preview') ? 'portfolio.form.save' : 'stocks.split.show') }}</x-ui.button>
        </form>

        <form method="POST" action="{{ route('stocks.events.destroy', $event->id) }}" class="border-t border-rule pt-4" x-data="confirmSubmit" data-confirm="{{ __('stocks.split.confirmDelete') }}" x-on:submit="check">
            @csrf
            @method('DELETE')
            <p class="mb-3 text-sm text-ink-2">{{ __('stocks.split.deleteHint') }}</p>
            <x-ui.button variant="danger">{{ __('portfolio.edit.delete') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>

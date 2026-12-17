{{-- Portföy kaydını düzenleme ve silme (ADR 0040). --}}
<x-layouts.app :title="__('portfolio.edit.title')">
    <p class="mb-2 text-sm"><a href="{{ route('portfolio.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('portfolio.back') }}</a></p>
    <x-ui.page-header :title="__('portfolio.edit.title')" :note="__('portfolio.edit.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="max-w-md space-y-8">
        <form method="POST" action="{{ route('portfolio.update', $trade->id) }}" class="space-y-4" x-data="tradeForm">
            @csrf
            @method('PUT')
            @include('portfolio.partials.fields')
            <x-ui.button>{{ __('portfolio.form.save') }}</x-ui.button>
        </form>

        <form method="POST" action="{{ route('portfolio.destroy', $trade->id) }}" class="border-t border-rule pt-4" x-data="confirmSubmit" data-confirm="{{ __('portfolio.edit.confirmDelete') }}" x-on:submit="check">
            @csrf
            @method('DELETE')
            <p class="mb-3 text-sm text-ink-2">{{ __('portfolio.edit.deleteHint') }}</p>
            <x-ui.button variant="danger">{{ __('portfolio.edit.delete') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>

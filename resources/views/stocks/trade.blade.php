{{-- Hisse kaydını düzenleme ve silme (ADR 0078). --}}
<x-layouts.app :title="__('portfolio.edit.title')">
    <p class="mb-2 text-sm"><a href="{{ route('stocks.show', $stock->id) }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ $stock->code }}</a></p>
    <x-ui.page-header :title="__('stocks.records.'.$trade->side, ['asset' => $stock->code])" :note="__('portfolio.edit.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="max-w-md space-y-8">
        <form method="POST" action="{{ route('stocks.trades.update', $trade->id) }}" class="space-y-4">
            @csrf
            @method('PUT')
            @include('stocks.partials.trade-fields', ['side' => $trade->side])
            <x-ui.button>{{ __('portfolio.form.save') }}</x-ui.button>
        </form>

        <form method="POST" action="{{ route('stocks.trades.destroy', $trade->id) }}" class="border-t border-rule pt-4" x-data="confirmSubmit" data-confirm="{{ __('portfolio.edit.confirmDelete') }}" x-on:submit="check">
            @csrf
            @method('DELETE')
            <p class="mb-3 text-sm text-ink-2">{{ __('portfolio.edit.deleteHint') }}</p>
            <x-ui.button variant="danger">{{ __('portfolio.edit.delete') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>

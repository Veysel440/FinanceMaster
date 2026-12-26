{{-- Borsa kavramları (ADR 0080): sabit metin, örnekli. Tavsiye ve sinyal içermez. --}}
<x-layouts.app :title="__('stocks.terms.title')">
    <p class="mb-2 flex gap-4 text-sm">
        <a href="{{ route('stocks.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.title') }}</a>
        <a href="{{ route('stocks.risk') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.risk.title') }}</a>
    </p>
    <x-ui.page-header :title="__('stocks.terms.title')" :note="__('stocks.terms.note')" />

    <dl class="max-w-prose divide-y divide-rule">
        @foreach (__('stocks.terms.items') as $item)
            <div class="py-4 first:pt-0">
                <dt class="font-serif text-lg font-semibold text-ink">{{ $item['name'] }}</dt>
                <dd class="mt-1 text-ink-2">{{ $item['text'] }}</dd>
                <dd class="figures mt-1.5 border-l-2 border-rule-strong pl-3 text-sm text-ink-2">{{ __('stocks.terms.example') }} {{ $item['example'] }}</dd>
            </div>
        @endforeach
    </dl>
</x-layouts.app>

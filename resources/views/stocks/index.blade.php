{{-- BIST hisselerinde arama (ADR 0077): kod ve ad. Fiyat dış sayfada görülür, uygulamaya alınmaz. --}}
@php
    $locale = app()->getLocale();
@endphp
<x-layouts.app :title="__('stocks.title')">
    <x-ui.page-header :title="__('stocks.title')" :note="__('stocks.note')" />
    <p class="mb-6 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        <a href="{{ route('stocks.risk') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.risk.title') }}</a>
        <a href="{{ route('stocks.terms') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.terms.title') }}</a>
    </p>

    @error('code')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <form method="GET" action="{{ route('stocks.index') }}" role="search" class="mb-6 flex max-w-xl flex-wrap items-end gap-3">
        <div class="min-w-0 flex-1 basis-56">
            <x-ui.field name="q" type="search" :label="__('stocks.search.label')" :value="$query" maxlength="60" autocomplete="off" :placeholder="__('stocks.search.placeholder')" id="ara" />
        </div>
        <x-ui.button variant="quiet"><x-icon name="search" :size="16" />{{ __('stocks.search.submit') }}</x-ui.button>
        @if ($query !== '')
            <x-ui.button variant="link" :href="route('stocks.index')">{{ __('stocks.search.clear') }}</x-ui.button>
        @endif
    </form>

    @if ($stocks->total() > 0)
        <x-ui.sheet :title="$query === '' ? __('stocks.list.all') : __('stocks.list.results')" id="hisseler">
            <x-slot:aside><span class="figures shrink-0 text-xs text-ink-3">{{ trans_choice('stocks.list.count', $stocks->total(), ['count' => $stocks->total()]) }}</span></x-slot:aside>
            <ul class="divide-y divide-rule">
                @foreach ($stocks as $stock)
                    <li class="flex items-center gap-3 px-4 py-2.5">
                        <div class="min-w-0 flex-1 sm:flex sm:items-baseline sm:gap-4">
                            <p class="w-16 shrink-0 font-semibold"><a href="{{ route('stocks.show', $stock->id) }}" class="text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink">{{ $stock->live_code }}</a></p>
                            <p class="text-sm break-words text-ink-2">{{ $stock->name ?? __('stocks.list.nameless') }}</p>
                        </div>
                        <a href="{{ $stock->priceUrl($locale) }}" target="_blank" rel="noopener noreferrer" class="shrink-0 py-1 text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                            {{ __('stocks.list.price') }}<span class="sr-only"> {{ __('stocks.list.priceSr', ['code' => $stock->live_code]) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($stocks->hasPages())
                <nav aria-label="{{ __('transactions.pagination.label') }}" class="flex items-center justify-between border-t border-rule px-4 py-2.5 text-sm">
                    @if ($stocks->previousPageUrl())<a href="{{ $stocks->previousPageUrl() }}" rel="prev" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.previous') }}</a>@else <span></span> @endif
                    <span class="figures text-ink-3">{{ __('transactions.pagination.pageOf', ['current' => $stocks->currentPage(), 'last' => $stocks->lastPage()]) }}</span>
                    @if ($stocks->nextPageUrl())<a href="{{ $stocks->nextPageUrl() }}" rel="next" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.next') }}</a>@else <span></span> @endif
                </nav>
            @endif
        </x-ui.sheet>
    @elseif ($query !== '')
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg break-words text-ink">{{ __('stocks.none.title', ['query' => $query]) }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('stocks.none.hint') }}</p>
            </div>
        </x-ui.sheet>
    @endif

    @if ($addable !== null)
        <form method="POST" action="{{ route('stocks.store') }}" class="mt-6 max-w-xl rounded-[4px] border border-rule bg-sheet p-4">
            @csrf
            <input type="hidden" name="code" value="{{ $addable }}">
            <p class="text-sm text-ink-2">{{ __('stocks.add.text', ['code' => $addable]) }}</p>
            <x-ui.button variant="quiet" class="mt-3"><x-icon name="plus" :size="16" />{{ __('stocks.add.submit', ['code' => $addable]) }}</x-ui.button>
        </form>
    @endif

    <p class="mt-4 max-w-[60ch] text-xs text-ink-3">
        @if ($syncedAt === null)
            {{ __('stocks.pending') }}
        @else
            {{ __('stocks.synced', ['date' => $syncedAt->timezone(\App\Support\BusinessDate::timezone())->locale($locale)->translatedFormat('j F Y')]) }}
        @endif
        {{ __('stocks.priceNote') }}
    </p>
</x-layouts.app>

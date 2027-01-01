{{-- BIST hisselerinde arama (ADR 0077): kod ve ad. Fiyat grafiği TradingView sayfasında açılır, uygulamaya alınmaz (ADR 0081). --}}
@php
    $locale = app()->getLocale();
    $chartUrl = fn (string $code) => 'https://'.($locale === 'tr' ? 'tr' : 'www').'.tradingview.com/symbols/BIST-'.$code.'/';
@endphp
<x-layouts.app :title="__('stocks.title')">
    @include('stocks.partials.nav')
    <x-ui.page-header :title="__('stocks.title')" :note="__('stocks.note')" />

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

    @if ($query === '' && $stocks->onFirstPage())
        @include('stocks.partials.watches')
    @endif

    @if ($stocks->total() > 0)
        <x-ui.sheet :title="$query === '' ? __('stocks.list.all') : __('stocks.list.results')" id="hisseler">
            <x-slot:aside><span class="figures shrink-0 text-xs text-ink-3">{{ trans_choice('stocks.list.count', $stocks->total(), ['count' => $stocks->total()]) }}</span></x-slot:aside>
            <ul class="divide-y divide-rule">
                @foreach ($stocks as $stock)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5">
                        <div class="min-w-0 flex-1 basis-24 sm:flex sm:items-baseline sm:gap-4">
                            <p class="w-16 shrink-0 font-semibold text-ink">{{ $stock->live_code }}</p>
                            <p class="text-sm break-words text-ink-2">{{ $stock->name ?? __('stocks.list.nameless') }}</p>
                        </div>
                        <x-ui.button variant="quiet" class="shrink-0" :href="$chartUrl($stock->live_code)" target="_blank" rel="noopener noreferrer"><span>{{ __('stocks.list.chart') }}<span class="sr-only"> {{ __('stocks.list.chartSr', ['code' => $stock->live_code]) }}</span></span></x-ui.button>
                        @if ($watches->contains('stock_id', $stock->id))
                            <span class="shrink-0 text-sm text-ink-3">{{ __('stocks.watch.on') }}</span>
                        @else
                            <form method="POST" action="{{ route('stocks.watch') }}" class="shrink-0">
                                @csrf
                                <input type="hidden" name="code" value="{{ $stock->live_code }}">
                                <x-ui.button variant="link">{{ __('stocks.watch.add') }}<span class="sr-only">: {{ $stock->live_code }}</span></x-ui.button>
                            </form>
                        @endif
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
        {{ __('stocks.chartNote') }}
    </p>
</x-layouts.app>

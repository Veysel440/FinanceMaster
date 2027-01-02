{{--
    İşlem defteri: filtreler adreste (GET formu, JavaScript gerekmez), kayıtlar
    gün gün; her günün başlığında o günün para birimi başına neti.
--}}
@php
    $note = $filteredAccount || $filteredProject
        ? null
        : ($filtering ? trans_choice('transactions.note.found', $page->total(), ['total' => $page->total()]) : ($page->total() > 0 ? trans_choice('transactions.note.total', $page->total(), ['total' => $page->total()]) : __('transactions.note.default')));
@endphp
<x-layouts.app :title="__('transactions.title')">
    <x-ui.page-header :title="__('transactions.title')" :note="$note">
        <x-slot:action>
            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="quiet" :href="url('/import')"><x-icon name="file-up" :size="16" />{{ __('transactions.importAction') }}</x-ui.button>
                <x-ui.button :href="route('transactions.create', array_filter(['hesap' => $filteredAccount?->id, 'proje' => $filteredProject?->id]))"><x-icon name="plus" :size="16" />{{ __('transactions.panel.title') }}</x-ui.button>
            </div>
        </x-slot:action>
    </x-ui.page-header>

    @if ($filteredAccount)
        <p class="-mt-3 mb-6 text-sm text-ink-2">
            {{ __('web.transactions.filteredBy') }} <strong class="font-semibold text-ink">{{ $filteredAccount->name }}</strong> ·
            <a href="{{ route('transactions.index', array_diff_key(request()->query(), ['hesap' => 1, 'page' => 1])) }}" class="underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('transactions.note.clearFilter') }}</a>
        </p>
    @endif

    @if ($filteredProject)
        <p class="-mt-3 mb-6 text-sm text-ink-2">
            {{ __('projects.transaction.filtered') }} <a href="{{ route('projects.show', $filteredProject->id) }}" class="font-semibold text-ink hover:text-accent">{{ $filteredProject->name }}</a> ·
            <a href="{{ route('transactions.index', array_diff_key(request()->query(), ['proje' => 1, 'page' => 1])) }}" class="underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('transactions.note.clearFilter') }}</a>
        </p>
    @endif

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <form method="GET" action="{{ route('transactions.index') }}" role="search" class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9.5rem_9.5rem_auto] sm:items-end xl:grid-cols-[minmax(0,1fr)_9rem_9.5rem_9.5rem_auto]">
        <div class="sm:col-span-full xl:col-span-1">
        @isset($filters['account_id'])
            <input type="hidden" name="hesap" value="{{ $filters['account_id'] }}">
        @endisset
        @isset($filters['project_id'])
            <input type="hidden" name="proje" value="{{ $filters['project_id'] }}">
        @endisset
        @isset($filters['category_id'])
            <input type="hidden" name="kategori" value="{{ $filters['category_id'] }}">
        @endisset
        <x-ui.field name="q" type="search" :label="__('transactions.filters.search')" :value="$filters['q'] ?? ''" maxlength="100" :placeholder="__('web.transactions.searchPlaceholder')" id="ara" />
        </div>
        <x-ui.select name="type" :label="__('transactions.filters.type')">
            <option value="">{{ __('transactions.filters.allTypes') }}</option>
            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>{{ __('transactions.ledger.expense') }}</option>
            <option value="income" @selected(($filters['type'] ?? '') === 'income')>{{ __('transactions.ledger.income') }}</option>
        </x-ui.select>
        <x-ui.field name="from" type="date" :label="__('transactions.filters.from')" :value="$filters['from'] ?? ''" />
        <x-ui.field name="to" type="date" :label="__('transactions.filters.to')" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2">
            <x-ui.button variant="quiet"><x-icon name="search" :size="16" />{{ __('web.transactions.apply') }}</x-ui.button>
            @if ($filtering)
                <x-ui.button variant="link" :href="route('transactions.index', array_filter(['hesap' => $filters['account_id'] ?? null, 'proje' => $filters['project_id'] ?? null]))">{{ __('transactions.filters.clear') }}</x-ui.button>
            @endif
        </div>
    </form>

    @if ($days === [])
        <x-ui.sheet>
            <div class="p-6">
                @if ($filtering)
                    <p class="font-serif text-lg text-ink">{{ __('transactions.filters.noResultsTitle') }}</p>
                    <p class="mt-1 text-sm text-ink-2">{{ __('transactions.filters.noResultsHint') }}</p>
                @else
                    <p class="font-serif text-lg text-ink">{{ __('transactions.ledger.emptyTitle') }}</p>
                    <p class="mt-1 text-sm text-ink-2">{{ __('transactions.ledger.emptyHint') }}</p>
                @endif
            </div>
        </x-ui.sheet>
    @else
        <section aria-label="{{ __('transactions.ledger.label') }}" class="rounded-[4px] border border-rule bg-sheet">
            @foreach ($days as $day)
                <div @class(['border-t border-rule' => ! $loop->first])>
                    <h2 class="flex items-baseline justify-between gap-3 bg-paper-2/60 px-4 py-2 text-sm">
                        <time datetime="{{ $day['date']->toDateString() }}" class="font-medium text-ink-2">{{ $day['date']->translatedFormat('j F Y, l') }}</time>
                        <span class="text-xs text-ink-3">
                            <span class="sr-only">{{ __('web.transactions.dayNet') }}:</span>
                            @foreach ($day['net'] as $code => $minor)
                                @if (! $loop->first) · @endif
                                <x-ui.amount :minor="abs($minor)" :currency="$code" :kind="$minor < 0 ? 'expense' : ($minor > 0 ? 'income' : null)" />
                            @endforeach
                        </span>
                    </h2>
                    <ul class="divide-y divide-rule">
                        @foreach ($day['items'] as $tx)
                            @php($label = $tx->description ?: $tx->category?->name)
                            <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 px-4 py-3 sm:flex">
                                <span class="row-span-2 min-w-0 flex-1">
                                    <span class="line-clamp-2 break-words text-ink">{{ $tx->description ?: $tx->category?->name }}</span>
                                    @if ($tx->splits->isNotEmpty())
                                        {{-- Bölünmüş kayıt: ana kategorinin payı ve ayrılanlar. --}}
                                        @php($code = $tx->amount->currency->value)
                                        <span class="flex flex-wrap gap-x-2 text-xs text-ink-2">
                                            <span class="sr-only">{{ __('transactions.split.shares') }}</span>
                                            <span>{{ $tx->category?->name }} <x-ui.amount :minor="abs($tx->amount->minor - $tx->splits->sum('amount_minor'))" :currency="$code" /></span>
                                            @foreach ($tx->splits as $share)
                                                <span>{{ $share->category?->name }} <x-ui.amount :minor="abs($share->amount_minor)" :currency="$code" /></span>
                                            @endforeach
                                        </span>
                                    @endif
                                    <span class="block text-xs break-words text-ink-3">
                                        {{ $tx->splits->isEmpty() ? $tx->category?->name : __('transactions.split.badge') }}@if ($tx->account) · {{ $tx->account->name }}@endif
                                        @if ($tx->project) · {{ $tx->project->name }}@endif
                                        @if ($tx->installment_plan_id) · {{ __('web.transactions.installment') }}@elseif ($tx->loan_id) · {{ __('web.transactions.loan') }}@elseif ($tx->term_deposit_id) · {{ __('web.transactions.deposit') }}@elseif ($tx->zakat_payment_id) · {{ __('web.transactions.zakat') }}@endif
                                        @if ($tx->isReversal()) · {{ __('web.transactions.reversal') }}@elseif ($tx->reversedMinor() > 0) · @if ($tx->isRefundable()){{ __('web.transactions.partlyReversed', ['amount' => \App\View\MoneyFormatter::format($tx->reversedMinor(), $tx->amount->currency->value, app()->getLocale(), \App\View\Privacy::enabled())]) }}@else{{ __('web.transactions.reversed') }}@endif @endif
                                    </span>
                                </span>
                                <span class="sr-only">{{ $tx->isReversal() ? __('web.transactions.reversal') : ($tx->type === 'income' ? __('transactions.ledger.income') : __('transactions.ledger.expense')) }}:</span>
                                <x-ui.amount :minor="$tx->amount->minor" :currency="$tx->amount->currency->value" :kind="$tx->type" class="font-medium" />
                                <span class="flex gap-0.5 justify-self-end">
                                    @unless ($tx->isReversal())
                                    <a href="{{ route('transactions.edit', $tx->id) }}" title="{{ __('transactions.ledger.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('transactions.ledger.editItem', ['item' => $label]) }}</span>
                                    </a>
                                    @endunless
                                    @if ($tx->isRefundable())
                                        <a href="{{ route('transactions.refund', $tx->id) }}" title="{{ __('web.refund.title') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <x-icon name="undo-2" :size="15" /><span class="sr-only">{{ __('web.refund.item', ['item' => $label]) }}</span>
                                        </a>
                                    @endif
                                    {{-- İadesi olan işlem silinmez; önce iade kaydı silinir (ADR 0071). --}}
                                    @unless ($tx->managedBy() || $tx->reversedMinor() > 0)
                                        <form method="POST" action="{{ route('transactions.destroy', $tx->id) }}" x-data="confirmSubmit" data-confirm="{{ __('transactions.toast.confirmDelete') }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('transactions.ledger.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('transactions.ledger.deleteItem', ['item' => $label]) }}</span>
                                            </button>
                                        </form>
                                    @endunless
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </section>

        @if ($page->lastPage() > 1)
            <nav aria-label="{{ __('transactions.pagination.label') }}" class="mt-4 flex items-center justify-between text-sm">
                @if ($page->onFirstPage())
                    <span class="text-ink-3" aria-disabled="true">{{ __('transactions.pagination.previous') }}</span>
                @else
                    <a href="{{ $page->previousPageUrl() }}" rel="prev" class="inline-flex items-center gap-1 text-ink-2 hover:text-ink"><x-icon name="chevron-left" :size="16" />{{ __('transactions.pagination.previous') }}</a>
                @endif
                <span class="figures text-ink-3" aria-current="page">{{ __('transactions.pagination.pageOf', ['current' => $page->currentPage(), 'last' => $page->lastPage()]) }}</span>
                @if ($page->hasMorePages())
                    <a href="{{ $page->nextPageUrl() }}" rel="next" class="inline-flex items-center gap-1 text-ink-2 hover:text-ink">{{ __('transactions.pagination.next') }}<x-icon name="chevron-right" :size="16" /></a>
                @else
                    <span class="text-ink-3" aria-disabled="true">{{ __('transactions.pagination.next') }}</span>
                @endif
            </nav>
        @endif
    @endif
</x-layouts.app>

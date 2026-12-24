{{-- Var olan işlemleri projeye bağlama (ADR 0067): projesi olmayan kayıtlar, süzgeç ve işaret kutuları. --}}
@php($locale = app()->getLocale())
<x-layouts.app :title="__('projects.link.title')">
    <p class="mb-2 text-sm"><a href="{{ route('projects.show', $project->id) }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('projects.link.back', ['name' => $project->name]) }}</a></p>
    <x-ui.page-header :title="__('projects.link.title')" :note="__('projects.link.note', ['name' => $project->name])" />

    @error('transaction_ids')<x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>@enderror

    <form method="GET" action="{{ route('projects.candidates', $project->id) }}" role="search" class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem_9.5rem_9.5rem_auto] sm:items-end">
        <x-ui.field name="q" type="search" :label="__('transactions.filters.search')" :value="$filters['q'] ?? ''" maxlength="100" :placeholder="__('web.transactions.searchPlaceholder')" id="ara" />
        <x-ui.select name="type" :label="__('transactions.filters.type')">
            <option value="">{{ __('transactions.filters.allTypes') }}</option>
            <option value="expense" @selected(($filters['type'] ?? '') === 'expense')>{{ __('transactions.ledger.expense') }}</option>
            <option value="income" @selected(($filters['type'] ?? '') === 'income')>{{ __('transactions.ledger.income') }}</option>
        </x-ui.select>
        <x-ui.field name="from" type="date" :label="__('transactions.filters.from')" :value="$filters['from'] ?? ''" />
        <x-ui.field name="to" type="date" :label="__('transactions.filters.to')" :value="$filters['to'] ?? ''" />
        <x-ui.button variant="quiet"><x-icon name="search" :size="16" />{{ __('web.transactions.apply') }}</x-ui.button>
    </form>

    @if ($items->isEmpty())
        <x-ui.sheet><p class="p-6 text-sm text-ink-2">{{ __('projects.link.empty') }}</p></x-ui.sheet>
    @else
        <form method="POST" action="{{ route('projects.link', $project->id) }}" x-data="checkAll">
            @csrf
            @if ($more)<p class="mb-3 text-sm text-ink-2">{{ __('projects.link.more', ['count' => $items->count()]) }}</p>@endif
            <x-ui.sheet :title="trans_choice('projects.list.count', $items->count(), ['count' => $items->count()])">
                <x-slot:aside><button type="button" x-cloak x-show="ready" x-on:click="toggle" class="text-sm text-accent underline-offset-2 hover:underline">{{ __('projects.link.all') }}</button></x-slot:aside>
                <ul class="divide-y divide-rule">
                    @foreach ($items as $tx)
                        <li>
                            <label class="flex cursor-pointer items-center gap-3 px-4 py-2 hover:bg-paper-2/60">
                                <input type="checkbox" name="transaction_ids[]" value="{{ $tx->id }}" class="size-4 shrink-0 accent-[var(--color-accent)]" @checked(in_array((string) $tx->id, array_map(strval(...), array_filter((array) old('transaction_ids'), is_scalar(...))), true))>
                                <span class="min-w-0 flex-1 text-sm text-ink">
                                    <span class="block truncate">{{ $tx->description ?: $tx->category?->name }}</span>
                                    <span class="block truncate text-xs text-ink-3">{{ $tx->date->locale($locale)->translatedFormat('j M Y') }} · {{ $tx->category?->name }}@if ($tx->account) · {{ $tx->account->name }}@endif</span>
                                </span>
                                <x-ui.amount :minor="$tx->amount->minor" :currency="$tx->currency" :kind="$tx->type" class="text-sm" />
                            </label>
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <x-ui.button>{{ __('projects.link.submit') }}</x-ui.button>
                <x-ui.button variant="link" :href="route('projects.show', $project->id)">{{ __('projects.form.cancel') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>

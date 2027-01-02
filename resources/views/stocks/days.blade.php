{{-- Borsa günleri (ADR 0098): kullanıcının yazdığı günler; takvime düşer ve hatırlatılır. --}}
@use('App\Models\StockDay')
@use('App\View\OldInput')
@php
    $kind = OldInput::text('kind', StockDay::IPO);
    $date = fn ($d) => $d->locale(app()->getLocale())->translatedFormat('j F Y');
@endphp
<x-layouts.app :title="__('stocks.days.title')">
    @include('stocks.partials.nav')
    <x-ui.page-header :title="__('stocks.days.title')" :note="__('stocks.days.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($next->isEmpty())
                <x-ui.sheet><p class="p-4 text-sm text-ink-2">{{ __('stocks.days.empty') }}</p></x-ui.sheet>
            @else
                <x-ui.sheet :title="__('stocks.days.next')">@include('stocks.partials.days', ['days' => $next])</x-ui.sheet>
            @endif
            @if ($past->isNotEmpty())
                <details>
                    <summary class="w-fit cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('stocks.days.past', ['count' => $past->count()]) }}</summary>
                    <x-ui.sheet class="mt-3">@include('stocks.partials.days', ['days' => $past])</x-ui.sheet>
                </details>
            @endif
        </div>

        <form method="POST" action="{{ route('stocks.days.store') }}" class="space-y-4 max-xl:max-w-xl" aria-labelledby="gun-ekle">
            @csrf
            <h2 id="gun-ekle" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('stocks.days.add') }}</h2>
            <x-ui.select name="kind" :label="__('stocks.days.kind')">
                @foreach (StockDay::KINDS as $k)
                    <option value="{{ $k }}" @selected($kind === $k)>{{ __('stocks.days.kinds.'.$k) }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.field name="name" :label="__('stocks.days.name')" maxlength="60" autocomplete="off" required />
            <x-ui.field name="on_date" type="date" :label="__('stocks.days.date')" :hint="__('stocks.days.dateHint')" :min="$today" required />
            <x-ui.button>{{ __('stocks.days.save') }}</x-ui.button>
        </form>
    </div>
</x-layouts.app>

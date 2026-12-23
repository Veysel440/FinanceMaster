{{--
    Finansal içgörüler (ADR 0062). Her içgörü kural, dönem ve dayanağıyla gösterilir;
    kullanıcı okur, erteler ya da gizler. Gizlilik modunda metindeki tutar ve oranlar gizlidir.
--}}
@use('App\Services\Insights\FinancialInsights')
@php
    $locale = app()->getLocale();
    $date = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
@endphp
<x-layouts.app :title="__('insights.title')">
    <x-ui.page-header :title="__('insights.title')" :note="__('insights.note')">
        <x-slot:action>
            <form method="POST" action="{{ route('insights.refresh') }}">
                @csrf
                <x-ui.button variant="quiet">{{ __('insights.refresh') }}</x-ui.button>
            </form>
        </x-slot:action>
    </x-ui.page-header>

    <nav aria-label="{{ __('insights.tabs.label') }}" class="mb-6 flex flex-wrap gap-x-5 gap-y-1 border-b border-rule text-sm">
        @foreach ($tabs as $key)
            <a href="{{ route('insights.index', $key === 'acik' ? [] : ['durum' => $key]) }}" @if ($key === $tab) aria-current="page" @endif
               @class(['-mb-px border-b-2 py-2', 'border-accent font-medium text-ink' => $key === $tab, 'border-transparent text-ink-2 hover:text-ink' => $key !== $tab])>{{ __('insights.tabs.'.$key) }}</a>
        @endforeach
    </nav>

    @if ($insights->isEmpty())
        <x-ui.sheet><p class="p-6 text-sm text-ink-2">{{ __('insights.empty.'.$tab) }}</p></x-ui.sheet>
    @else
        <ul class="space-y-4">
            @foreach ($insights as $insight)
                @php($text = $texts[$insight->id])
                <li class="rounded-[4px] border border-rule bg-sheet p-5">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <h2 class="min-w-0 font-serif text-lg font-semibold break-words text-ink">{{ $text['title'] }}</h2>
                        <x-ui.tag>{{ __('insights.severity.'.$insight->severity) }}</x-ui.tag>
                        @if ($insight->status() === 'new')<x-ui.tag>{{ __('insights.isNew') }}</x-ui.tag>@endif
                    </div>
                    <p class="mt-1 max-w-[70ch] text-sm text-ink-2">{{ $text['body'] }}</p>
                    <p class="mt-1 max-w-[70ch] text-xs text-ink-3">{{ $text['basis'] }} {{ $insight->status() === 'snoozed' ? __('insights.until', ['date' => $date($insight->snoozed_until)]) : __('insights.created', ['date' => $date($insight->created_at)]) }}.</p>
                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                        <a href="{{ $text['url'] }}" class="font-medium text-accent underline underline-offset-2">{{ $text['action'] }}<span class="sr-only">: {{ $text['title'] }}</span></a>
                        @if ($tab === 'acik')
                            @if ($insight->status() === 'new')
                                <form method="POST" action="{{ route('insights.read', $insight->id) }}">@csrf<button class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('insights.read') }}<span class="sr-only">: {{ $text['title'] }}</span></button></form>
                            @endif
                            @foreach (FinancialInsights::SNOOZE_DAYS as $days)
                                <form method="POST" action="{{ route('insights.snooze', $insight->id) }}">@csrf<input type="hidden" name="days" value="{{ $days }}"><button class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('insights.snooze', ['days' => $days]) }}<span class="sr-only">: {{ $text['title'] }}</span></button></form>
                            @endforeach
                            <form method="POST" action="{{ route('insights.dismiss', $insight->id) }}">@csrf<button class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('insights.dismiss') }}<span class="sr-only">: {{ $text['title'] }}</span></button></form>
                        @else
                            <form method="POST" action="{{ route('insights.restore', $insight->id) }}">@csrf<button class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('insights.restore') }}<span class="sr-only">: {{ $text['title'] }}</span></button></form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($insights->hasPages())
            <nav class="mt-6 flex items-center justify-between text-sm" aria-label="{{ __('transactions.pagination.label') }}">
                @if ($insights->previousPageUrl())<a href="{{ $insights->previousPageUrl() }}" rel="prev" class="text-accent underline underline-offset-2">← {{ __('transactions.pagination.previous') }}</a>@else<span></span>@endif
                <span class="text-ink-3">{{ $insights->currentPage() }} / {{ $insights->lastPage() }}</span>
                @if ($insights->nextPageUrl())<a href="{{ $insights->nextPageUrl() }}" rel="next" class="text-accent underline underline-offset-2">{{ __('transactions.pagination.next') }} →</a>@else<span></span>@endif
            </nav>
        @endif
    @endif

    <details class="mt-8 max-w-xl" @if ($errors->any()) open @endif>
        <summary class="cursor-pointer font-serif text-lg font-semibold text-ink">{{ __('insights.preferences.title') }}</summary>
        <form method="POST" action="{{ route('insights.preferences') }}" class="mt-3 space-y-2 text-sm">
            @csrf
            @method('PUT')
            @foreach ($groups as $group)
                <label class="flex items-center gap-2"><input type="checkbox" name="shown[]" value="{{ $group }}" @checked(! in_array($group, $muted, true)) class="size-4 accent-accent"> {{ __('insights.preferences.group.'.$group) }}</label>
            @endforeach
            <x-ui.button class="mt-2">{{ __('insights.preferences.save') }}</x-ui.button>
        </form>
    </details>
</x-layouts.app>

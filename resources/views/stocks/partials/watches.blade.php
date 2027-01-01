{{-- Takip listesi (ADR 0097): hisse, not ve grafik bağlantısı; fiyat ve adet yoktur. --}}
<x-ui.sheet :title="__('stocks.watch.title')" id="takip" class="mb-8 scroll-mt-20">
    @if ($watches->isEmpty())
        <p class="p-4 text-sm text-ink-2">{{ __('stocks.watch.empty') }}</p>
    @else
        <ul class="divide-y divide-rule">
            @foreach ($watches as $w)
                @php($live = $w->stock->live_code)
                <li class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="min-w-0 flex-1 basis-40 sm:flex sm:items-baseline sm:gap-4">
                            <p class="w-16 shrink-0 font-semibold text-ink">{{ $w->stock->code }}</p>
                            <p class="text-sm break-words text-ink-2">{{ $w->stock->name ?? __('stocks.list.nameless') }}@if ($live === null) · {{ __('stocks.watch.gone') }}@endif</p>
                        </div>
                        @if ($live !== null)
                            <x-ui.button variant="quiet" class="shrink-0" :href="$chartUrl($live)" target="_blank" rel="noopener noreferrer"><span>{{ __('stocks.list.chart') }}<span class="sr-only"> {{ __('stocks.list.chartSr', ['code' => $live]) }}</span></span></x-ui.button>
                        @endif
                        <form method="POST" action="{{ route('stocks.unwatch', $w->id) }}" x-data="confirmSubmit" data-confirm="{{ __('stocks.watch.confirm') }}" x-on:submit="check">
                            @csrf @method('DELETE')
                            <x-ui.button variant="link">{{ __('stocks.watch.remove') }}<span class="sr-only">: {{ $w->stock->code }}</span></x-ui.button>
                        </form>
                    </div>
                    @if ($w->note)
                        <p class="mt-1 max-w-prose text-sm break-words text-ink">{{ $w->note }}</p>
                    @endif
                    @if ($live !== null)
                        <details class="mt-1">
                            <summary class="w-fit cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __($w->note ? 'stocks.watch.editNote' : 'stocks.watch.addNote') }}<span class="sr-only">: {{ $w->stock->code }}</span></summary>
                            <form method="POST" action="{{ route('stocks.watch') }}" class="mt-2 flex max-w-xl flex-wrap items-end gap-3">
                                @csrf
                                <input type="hidden" name="code" value="{{ $live }}">
                                <input type="hidden" name="_form" value="not-{{ $w->id }}">
                                <div class="min-w-0 flex-1 basis-56">
                                    <x-ui.field name="note" :id="'not-'.$w->id" :form="'not-'.$w->id" :bag="old('_form') === 'not-'.$w->id ? 'default' : 'none'" :label="__('stocks.watch.note')" :hint="__('stocks.watch.noteHint')" :value="$w->note" maxlength="200" autocomplete="off" />
                                </div>
                                <x-ui.button variant="quiet">{{ __('stocks.watch.save') }}</x-ui.button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.sheet>

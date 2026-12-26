{{-- Hisseye bağlı gelirler (ADR 0081). $money ve $date hisse sayfasından gelir. --}}
<x-ui.sheet :title="__('stocks.dividend.title')" id="temettuler">
    <ul class="divide-y divide-rule">
        @foreach ($dividends as $d)
            <li class="flex items-start gap-3 px-4 py-2.5">
                <div class="min-w-0 flex-1 sm:flex sm:gap-3">
                    <time datetime="{{ $d->date->toDateString() }}" class="figures block w-20 shrink-0 pt-0.5 text-xs text-ink-3">{{ $date($d->date) }}</time>
                    <div class="min-w-0">
                        <p class="text-sm break-words text-ink">{{ $d->description ?: __('stocks.dividend.category') }}</p>
                        <p class="text-xs text-ink-3">{{ $d->account?->name }}</p>
                        @if (config('stocks.enabled'))
                            <form method="POST" action="{{ route('stocks.dividends.destroy', $d->id) }}" class="mt-0.5">
                                @csrf
                                @method('DELETE')
                                <button class="text-xs text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.dividend.unlink') }}<span class="sr-only"> ({{ $date($d->date) }})</span></button>
                            </form>
                        @endif
                    </div>
                </div>
                <p class="figures shrink-0 text-right text-sm text-income">{{ $money($d->amount->minor) }}</p>
                <a href="{{ route('transactions.edit', $d->id) }}" class="-mr-1.5 rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                    <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('portfolio.records.edit', ['date' => $date($d->date)]) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</x-ui.sheet>

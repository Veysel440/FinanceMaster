<ul class="divide-y divide-rule">
    @foreach ($days as $d)
        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3">
            <div class="min-w-0 flex-1 basis-40">
                <p class="font-semibold break-words text-ink">{{ $d->name }}</p>
                <p class="text-sm text-ink-2">{{ __('stocks.days.kinds.'.$d->kind) }} · {{ $date($d->on_date) }}</p>
            </div>
            <form method="POST" action="{{ route('stocks.days.destroy', $d->id) }}" x-data="confirmSubmit" data-confirm="{{ __('stocks.days.confirm') }}" x-on:submit="check">
                @csrf @method('DELETE')
                <x-ui.button variant="link">{{ __('stocks.days.remove') }}<span class="sr-only">: {{ $d->name }}</span></x-ui.button>
            </form>
        </li>
    @endforeach
</ul>

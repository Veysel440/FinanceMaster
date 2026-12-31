{{-- İzlenen bir ürün (ADR 0086). Az gün kalan satır vurgulanır. --}}
@php
    [$returnUntil, $warrantyUntil, $proves] = [$w->returnUntil(), $w->warrantyUntil(), $w->sellerProvesUntil()];
    $rows = [
        'return' => [$returnUntil, 3, __($w->return_days === 0 ? 'warranty.noReturn' : 'warranty.unknownReturn')],
        'warranty' => [$warrantyUntil, 30, __('warranty.noWarranty')],
    ];
@endphp
<li @if ($editing?->id === $w->id) aria-current="true" @endif @class(['rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $w->id])>
    <div class="flex flex-wrap items-baseline gap-2">
        <h2 class="min-w-0 font-serif text-lg font-semibold break-words text-ink">{{ $w->name }}</h2>
        <x-ui.tag>{{ __($w->online ? 'warranty.online' : 'warranty.store') }}</x-ui.tag>
    </div>
    <p class="figures mt-1 text-xs break-words text-ink-3">
        @if ($w->seller){{ $w->seller }} · @endif{{ __('warranty.delivered', ['date' => $day($w->delivered_on)]) }}
        @if ($w->transaction) · <a href="{{ route('transactions.edit', $w->transaction->id) }}" class="text-accent underline underline-offset-2">{{ __('warranty.purchase') }}<span class="sr-only">: {{ $w->name }}</span></a>@endif
    </p>

    <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($rows as $key => [$until, $soon, $none])
            @php($left = $until === null ? null : (int) $today->diffInDays($until))
            <div>
                <dt class="text-xs text-ink-3">{{ __('warranty.'.$key) }}</dt>
                @if ($until === null)
                    <dd class="text-sm text-ink-3">{{ $none }}</dd>
                @elseif ($left < 0)
                    <dd class="figures text-sm text-ink-3">{{ __('warranty.ended', ['date' => $day($until)]) }}</dd>
                @else
                    <dd @class(['figures text-sm', 'font-semibold text-accent' => $left <= $soon, 'text-ink' => $left > $soon])>{{ trans_choice('warranty.left', $left, ['count' => $left]) }}<span class="block text-xs font-normal text-ink-3">{{ __('warranty.until', ['date' => $day($until)]) }}</span></dd>
                @endif
            </div>
        @endforeach
    </dl>
    @if ($w->repair_days > 0 && $warrantyUntil)
        <p class="mt-2 text-xs text-ink-3">{{ trans_choice('warranty.repair', $w->repair_days, ['count' => $w->repair_days]) }}</p>
    @endif
    @if ($proves->gte($today))
        <p class="figures mt-2 text-xs text-ink-3">{{ __('warranty.sellerProves', ['date' => $day($proves)]) }}</p>
    @endif

    <div class="mt-3 flex flex-wrap items-center gap-2">
        <x-ui.button variant="link" :href="route('warranties.index', ['duzenle' => $w->id]).'#urun-baslik'">{{ __('warranty.edit') }}<span class="sr-only">: {{ $w->name }}</span></x-ui.button>
        <form method="POST" action="{{ route('warranties.close', $w->id) }}">
            @csrf @method('PUT')
            <input type="hidden" name="closed" value="1">
            <x-ui.button variant="link">{{ __('warranty.close') }}<span class="sr-only">: {{ $w->name }}</span></x-ui.button>
        </form>
        @include('warranties.partials.delete')
    </div>
</li>

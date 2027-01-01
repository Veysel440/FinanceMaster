{{-- Bir gün (ADR 0093): sıradaki toplanma, kullanıcının sırası, alacak ya da borç ve dönemler. --}}
@use('App\Domain\Portfolio\Trade')
@use('App\View\CircleText')
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@php
    $amount = fn (int $n) => CircleText::amount($n, $c, $locale, $masked);
    $next = $c->nextRound($today);
    $missed = $c->missed($today)->count();
    $mine = $c->rounds->where('mine', true);
    $balance = $c->balance();
    $rate = $rates[$c->asset] ?? null;
    // Dönem işaretlenince liste açık kalsın.
    $isOpen = in_array($c->id, [$marking?->savings_circle_id, $editingRound?->savings_circle_id, session('circle')], true);
@endphp
<li id="gun-{{ $c->id }}" @if ($editing?->id === $c->id) aria-current="true" @endif @class(['scroll-mt-6 rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $c->id])>
    <h2 class="font-serif text-lg font-semibold break-words text-ink">{{ $c->name }}</h2>
    <p class="figures text-sm text-ink-2">{{ __('circle.summary', ['frequency' => __('circle.frequency.'.$c->frequency), 'amount' => $amount($c->quantity), 'count' => $c->rounds->count()]) }}@if ($c->shares > 1) · {{ __('circle.myShares', ['count' => $c->shares]) }}@endif</p>

    <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div>
            <dt class="text-xs text-ink-3">{{ __('circle.next') }}</dt>
            @if ($next === null)
                <dd class="text-sm text-ink-3">{{ __('circle.noNext') }}</dd>
            @else
                @php($left = (int) $today->diffInDays($next->due_on))
                <dd @class(['figures text-sm', 'font-semibold text-accent' => $left <= 7, 'text-ink' => $left > 7])>{{ trans_choice('circle.left', $left, ['count' => $left]) }}<span class="block text-xs font-normal text-ink-3">{{ $day($next->due_on) }}</span><span class="block font-normal break-words text-ink">{{ __($next->mine ? 'circle.take' : ($next->person === null ? 'circle.give' : 'circle.giveTo'), ['amount' => $amount($c->amountOf($next)), 'person' => DebtText::person((string) $next->person)]) }}</span></dd>
            @endif
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __('circle.turn') }}</dt>
            @foreach ($mine as $r)
                <dd class="figures text-sm text-ink">{{ __('circle.turnOf', ['number' => $r->number]) }}<span class="text-xs text-ink-3"> · {{ $day($r->due_on) }}@if ($r->done_on) · {{ __('circle.turnTaken') }}@endif</span></dd>
            @endforeach
            @if ($mine->count() < $c->shares)
                <dd class="text-sm text-ink-3">{{ __($mine->isEmpty() ? 'circle.turnUnknown' : 'circle.turnRest') }}</dd>
            @endif
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __('circle.state') }}</dt>
            <dd class="figures text-sm font-semibold text-ink">{{ $balance === 0 ? __('circle.even') : __($balance > 0 ? 'circle.owed' : 'circle.owing', ['amount' => $amount(abs($balance))]) }}
                @if ($balance !== 0 && $rate !== null)
                    <span class="block text-xs font-normal text-ink-3">{{ __($rate->isStale() ? 'circle.aboutOld' : 'circle.about', ['amount' => MoneyFormatter::format(Trade::worth(abs($balance), $balance > 0 ? $rate->buy : $rate->sell), 'TRY', $locale, $masked), 'date' => $day($rate->quotedAt)]) }}</span>
                @endif
            </dd>
        </div>
    </dl>

    @if ($missed > 0)
        <form method="POST" action="{{ route('circles.missed', $c->id) }}" class="mt-3 flex flex-wrap items-baseline gap-x-2 text-sm text-ink-2">
            @csrf @method('PUT')
            <span>{{ trans_choice('circle.missed', $missed, ['count' => $missed]) }}</span>
            <x-ui.button variant="link">{{ __('circle.markMissed') }}<span class="sr-only">: {{ $c->name }}</span></x-ui.button>
        </form>
    @endif

    <details class="mt-3 border-t border-rule pt-3" @if ($isOpen) open @endif>
        <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('circle.rounds', ['done' => $c->rounds->whereNotNull('done_on')->count(), 'total' => $c->rounds->count()]) }}</summary>
        <ol class="mt-2 divide-y divide-rule border-y border-rule text-sm">
            @foreach ($c->rounds as $r)
                @php($label = __('circle.round.label', ['number' => $r->number]))
                <li @class(['flex flex-wrap items-center gap-x-3 gap-y-1 py-2', 'font-semibold' => $r->mine])>
                    <span class="min-w-0 flex-1 basis-44 break-words text-ink">{{ $label }}<span class="figures text-xs font-normal text-ink-3"> · {{ $day($r->due_on) }}</span>
                        @if ($r->mine || $r->person !== null)<span class="block text-xs font-normal text-ink-2">{{ $r->mine ? __('circle.round.mine') : DebtText::person($r->person) }}</span>@endif</span>
                    <span class="figures text-ink">{{ $r->mine ? '+' : '−' }}{{ $amount($c->amountOf($r)) }}@if ($r->done_on)<span class="text-xs font-normal text-ink-3"> · {{ __($r->mine ? 'circle.round.taken' : 'circle.round.given') }}</span>@endif
                        @if ($r->portfolio_trade_id || $r->transfer_id)<span class="block text-right text-xs font-normal text-ink-3">{{ __($r->transfer_id ? 'circle.round.inAccount' : 'circle.round.inPortfolio') }}</span>@endif</span>
                    <span class="flex items-center gap-3 font-normal">
                        @if ($r->done_on)
                            <form method="POST" action="{{ route('circles.mark', [$c->id, $r->number]) }}">
                                @csrf @method('PUT')
                                <input type="hidden" name="done" value="0">
                                <x-ui.button variant="link">{{ __('circle.round.undo') }}<span class="sr-only">: {{ $label }}</span></x-ui.button>
                            </form>
                        @else
                            <x-ui.button variant="link" :href="route('circles.index', ['isaretle' => $r->id]).'#gun-baslik'">{{ __($r->mine ? 'circle.round.markTaken' : 'circle.round.markGiven') }}<span class="sr-only">: {{ $label }}</span></x-ui.button>
                        @endif
                        <x-ui.button variant="link" :href="route('circles.index', ['donem' => $r->id]).'#gun-baslik'">{{ __('circle.round.edit') }}<span class="sr-only">: {{ $label }}</span></x-ui.button>
                    </span>
                </li>
            @endforeach
        </ol>
    </details>

    <div class="mt-3 flex flex-wrap items-center gap-2">
        <x-ui.button variant="link" :href="route('circles.index', ['duzenle' => $c->id]).'#gun-baslik'">{{ __('circle.edit') }}<span class="sr-only">: {{ $c->name }}</span></x-ui.button>
        <form method="POST" action="{{ route('circles.destroy', $c->id) }}" x-data="confirmSubmit" data-confirm="{{ __('circle.confirmDelete') }}" x-on:submit="check">
            @csrf @method('DELETE')
            <x-ui.button variant="danger">{{ __('circle.delete') }}<span class="sr-only">: {{ $c->name }}</span></x-ui.button>
        </form>
    </div>
</li>

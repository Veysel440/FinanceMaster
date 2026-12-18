{{-- Yazılmış kredi ödemesi. --}}
<li class="flex items-baseline justify-between gap-3 px-4 py-2.5 text-sm">
    <span class="min-w-0 text-ink-2">
        {{ $date($p->paid_on) }}
        <span class="block text-xs text-ink-3">
            {{ $p->number !== null ? $p->number.'/'.$loan->totalCount() : __('debts.schedule.'.($p->is($last) && ! $loan->isOpen() ? 'early' : 'extra')) }}
            @if ($p->transfer_id === null && $p->transaction_id === null) · {{ __('debts.schedule.unposted') }}@endif
        </span>
    </span>
    <span class="figures shrink-0 text-right text-ink">
        {{ $money($p->principal_minor + $p->interest_minor) }}
        <span class="block text-xs text-ink-3">{{ $money($p->principal_minor) }} + {{ $money($p->interest_minor) }}</span>
    </span>
</li>

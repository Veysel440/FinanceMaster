{{-- İzlenen plan (ADR 0084). $tracked: TrackedPayoff::for; $money. --}}
@php
    $locale = app()->getLocale();
    $status = $tracked['status'];
    $my = fn ($d) => $d->locale($locale)->translatedFormat('F Y');
    $tone = ['started' => 'plain', 'on_track' => 'good', 'behind' => 'bad', 'done' => 'good'][$status];
@endphp
<section aria-labelledby="planin" @class(['mb-8 rounded-[4px] border bg-sheet p-4', 'border-danger' => $status === 'behind', 'border-rule' => $status !== 'behind'])>
    <h2 id="planin" class="flex flex-wrap items-baseline gap-2 font-serif text-lg font-semibold text-ink">{{ __('cards.payoff.tracked') }} <x-ui.tag :tone="$tone" class="font-sans">{{ __('cards.payoff.status.'.$status) }}</x-ui.tag></h2>
    <p class="figures mt-2 text-ink">{{ __('cards.payoff.statusText.'.$status, ['owed' => $money($tracked['owed']), 'expected' => $money($tracked['expected'] ?? 0), 'behind' => $money($tracked['behind'])]) }}</p>
    <p class="figures mt-1 text-sm text-ink-2">
        {{ __('cards.payoff.plannedEnd', ['amount' => $money($tracked['plan']->monthly_minor), 'date' => $my($tracked['planned_end'])]) }}
        @if ($tracked['current_end']?->notEqualTo($tracked['planned_end'])){{ __('cards.payoff.currentEnd', ['date' => $my($tracked['current_end'])]) }}@elseif ($tracked['current_end'] === null && $tracked['least'] !== null){{ __('cards.payoff.nowShort', ['amount' => $money($tracked['least'])]) }}@endif
    </p>
    @if ($tracked['next'] !== [])
        <h3 class="mt-3 text-sm font-medium text-ink">{{ __('cards.payoff.firstPayment', ['month' => $tracked['next_month']->locale($locale)->translatedFormat('F')]) }}</h3>
        <dl class="figures mt-1 grid max-w-md grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm text-ink-2">
            @foreach ($tracked['next'] as $p)
                <dt class="min-w-0 break-words">{{ $p['name'] }}</dt><dd class="text-right text-ink">{{ $money($p['amount']) }}</dd>
            @endforeach
        </dl>
    @endif
    <form method="POST" action="{{ route('cards.payoff.untrack') }}" class="mt-3" x-data="confirmSubmit" data-confirm="{{ __('cards.payoff.confirmUntrack') }}" x-on:submit="check">
        @csrf @method('DELETE')
        <x-ui.button variant="link">{{ __('cards.payoff.untrack') }}</x-ui.button>
    </form>
</section>

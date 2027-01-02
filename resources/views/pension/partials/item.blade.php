{{-- Bir emeklilik sözleşmesi (ADR 0102): birikim, hak edilen devlet katkısı, bugün ve emeklilikte ele geçecek. --}}
@use('App\Domain\Pension\PensionRules')
@php
    $rates = $c->rates($today);
    $now = $c->payout($rates);
    $retired = $c->canRetire($today);
    $next = $retired ? null : PensionRules::nextStep($c->started_on, $today);
@endphp
<li id="bes-{{ $c->id }}" @if ($editing?->id === $c->id) aria-current="true" @endif @class(['scroll-mt-24 rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $c->id])>
    <h2 class="font-serif text-lg font-semibold break-words text-ink">{{ $c->company }}</h2>
    <p class="figures text-sm text-ink-2">{{ __('pension.summary', ['started' => $day($c->started_on), 'valued' => $day($c->valued_on)]) }}</p>

    <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <dt class="text-xs text-ink-3">{{ __('pension.total') }}</dt>
            <dd class="figures text-sm text-ink">{{ $money($c->total()) }}<span class="block text-xs text-ink-3">{{ __('pension.totalNote', ['paid' => $money($c->paid_minor), 'state' => $money($c->state_value_minor)]) }}</span></dd>
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __('pension.vested') }}</dt>
            <dd class="figures text-sm text-ink">{{ $money($now['vested']) }} ({{ __('pension.vestedRate', ['rate' => $rates['vested']]) }})<span class="block text-xs text-ink-3">{{ $next ? __('pension.next', ['date' => $day($next['on']), 'rate' => $next['vested']]) : __($retired ? 'pension.vestedAll' : 'pension.nextRetirement') }}</span></dd>
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __($retired ? 'pension.retireNow' : 'pension.leaveToday') }}</dt>
            <dd class="figures text-sm font-semibold text-ink">{{ $money($now['net']) }}<span class="block text-xs font-normal text-ink-3">{{ __('pension.taxNote', ['rate' => $rates['tax'], 'tax' => $money($now['tax'])]) }}</span></dd>
        </div>
    </dl>

    @if ($retired)
        <p class="mt-3 text-sm text-ink-2">{{ __('pension.retired', ['date' => $day($c->retires_on)]) }}</p>
    @else
        <p class="figures mt-3 text-sm text-ink-2">{{ __('pension.lost', ['lost' => $money($now['lost'])]) }} {{ __($c->retires_on ? 'pension.atRetirementOn' : 'pension.atRetirement', ['date' => $c->retires_on ? $day($c->retires_on) : '', 'net' => $money($c->payout(PensionRules::RETIRED)['net'])]) }}</p>
    @endif

    <div class="mt-3 flex flex-wrap items-center gap-2">
        <x-ui.button variant="link" :href="route('pension.index', ['duzenle' => $c->id]).'#bes-baslik'">{{ __('pension.edit') }}<span class="sr-only">: {{ $c->company }}</span></x-ui.button>
        <form method="POST" action="{{ route('pension.destroy', $c->id) }}" x-data="confirmSubmit" data-confirm="{{ __('pension.confirmDelete') }}" x-on:submit="check">
            @csrf @method('DELETE')
            <x-ui.button variant="danger">{{ __('pension.delete') }}<span class="sr-only">: {{ $c->company }}</span></x-ui.button>
        </form>
    </div>
</li>

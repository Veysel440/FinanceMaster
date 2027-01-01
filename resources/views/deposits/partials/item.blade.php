{{-- Süren bir vadeli hesap (ADR 0095). Vadesine bir hafta kalan ya da dolan vurgulanır. --}}
@use('App\View\PercentText')
@php
    $earnings = $d->earnings();
    $left = (int) $today->diffInDays($d->matures_on);
    $chosen = in_array($d->id, [$editing?->id, $closing?->id, $renewing?->id], true);
@endphp
<li id="vade-{{ $d->id }}" @if ($chosen) aria-current="true" @endif @class(['scroll-mt-24 rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $chosen])>
    <h2 class="font-serif text-lg font-semibold break-words text-ink">{{ $d->bank }}</h2>
    <p class="figures text-sm text-ink-2">{{ __('deposit.summary', ['rate' => PercentText::basisPoints($d->rate), 'days' => $d->days()]) }}</p>

    <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <dt class="text-xs text-ink-3">{{ __('deposit.matures') }}</dt>
            <dd @class(['figures text-sm', 'font-semibold text-accent' => $left <= 7, 'text-ink' => $left > 7])>{{ $left < 0 ? __('deposit.mature') : trans_choice('deposit.left', $left, ['count' => $left]) }}<span class="block text-xs font-normal text-ink-3">{{ $day($d->matures_on) }}</span></dd>
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __('deposit.net') }}</dt>
            <dd class="figures text-sm text-ink">{{ $money($earnings['net'], $d->currency) }}<span class="block text-xs text-ink-3">{{ __('deposit.netNote', ['gross' => $money($earnings['gross'], $d->currency), 'rate' => PercentText::basisPoints($d->taxRate()), 'tax' => $money($earnings['tax'], $d->currency)]) }}</span></dd>
        </div>
        <div>
            <dt class="text-xs text-ink-3">{{ __('deposit.receive') }}</dt>
            <dd class="figures text-sm font-semibold text-ink">{{ $money($d->total(), $d->currency) }}<span class="block text-xs font-normal text-ink-3">{{ __('deposit.principal', ['amount' => $money($d->principal_minor, $d->currency)]) }}</span></dd>
        </div>
    </dl>

    <div class="mt-3 flex flex-wrap items-center gap-2">
        @if ($left <= 0)
            <x-ui.button variant="link" :href="route('deposits.index', ['yenile' => $d->id]).'#vade-baslik'">{{ __('deposit.renew') }}<span class="sr-only">: {{ $d->bank }}</span></x-ui.button>
        @endif
        <x-ui.button variant="link" :href="route('deposits.index', ['kapat' => $d->id]).'#vade-baslik'">{{ __($left <= 0 ? 'deposit.close' : 'deposit.closeEarly') }}<span class="sr-only">: {{ $d->bank }}</span></x-ui.button>
        <x-ui.button variant="link" :href="route('deposits.index', ['duzenle' => $d->id]).'#vade-baslik'">{{ __('deposit.edit') }}<span class="sr-only">: {{ $d->bank }}</span></x-ui.button>
        @include('deposits.partials.delete')
    </div>
</li>

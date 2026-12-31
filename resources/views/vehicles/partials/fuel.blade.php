{{-- Aracın tüketimi, kilometre başına maliyeti ve son yakıt kayıtları (ADR 0090). --}}
@use('App\View\MoneyInput')
@php
    $r = $fuel[$v->id];
    $number = fn (int $n) => \Illuminate\Support\Number::format($n, locale: $locale);
    $sep = $locale === 'tr' ? ',' : '.';
    $tenths = fn (int $n) => $number(intdiv($n, 10)).$sep.($n % 10);
@endphp
<div class="mt-3 border-t border-rule pt-3 text-sm">
    <p class="text-xs text-ink-3">{{ __('vehicle.fuel.title') }}</p>
    @if ($r['average'] !== null)
        <p class="figures text-ink">{{ __('vehicle.fuel.average', ['litres' => $tenths($r['average'])]) }} <span class="text-xs text-ink-3">{{ __('vehicle.fuel.over', ['km' => $number($r['km'])]) }}@if ($r['latest'] !== $r['average']) · {{ __('vehicle.fuel.latest', ['litres' => $tenths($r['latest'])]) }}@endif</span></p>
        @if ($r['per_km'] !== null)
            <p class="figures text-ink">{{ __('vehicle.fuel.perKm', ['amount' => $money($r['per_km'], $r['currency'])]) }}</p>
        @endif
    @else
        <p class="text-ink-2">{{ __($r['fills']->isEmpty() ? 'vehicle.fuel.empty' : 'vehicle.fuel.needFull') }}</p>
    @endif
    @if ($r['total_per_km'] !== null)
        <p class="figures text-ink">{{ __('vehicle.fuel.totalPerKm', ['amount' => $money($r['total_per_km'], $r['currency'])]) }} <span class="text-xs text-ink-3">{{ __('vehicle.fuel.totalOver', ['from' => $day($r['fills']->first()->transaction->date), 'to' => $day($r['fills']->last()->transaction->date), 'km' => $number($r['total_km'])]) }}</span></p>
    @endif
    @if ($r['fills']->isNotEmpty())
        <details class="mt-1">
            <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('vehicle.fuel.list', ['count' => $r['fills']->count()]) }}</summary>
            <ul class="figures mt-1 divide-y divide-rule text-xs text-ink-2">
                @foreach ($r['fills']->reverse()->take(10) as $f)
                    <li class="flex flex-wrap gap-x-3 py-1.5">
                        <a href="{{ route('transactions.edit', $f->transaction_id) }}" class="text-accent underline underline-offset-2">{{ $day($f->transaction->date) }}</a>
                        <span>{{ $number($f->odometer_km) }} km</span>
                        <span>{{ MoneyInput::value($f->centilitres) }} L{{ $f->is_full ? '' : ' · '.__('vehicle.fuel.partial') }}</span>
                        <span class="ml-auto">{{ $money($f->transaction->amount->minor - $f->transaction->reversedMinor(), $f->transaction->currency) }}</span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    <p class="mt-1 text-xs"><a href="{{ route('transactions.create', ['arac' => $v->id]) }}" class="text-accent underline underline-offset-2">{{ __('vehicle.fuel.add') }}<span class="sr-only">: {{ $v->name }}</span></a></p>
</div>

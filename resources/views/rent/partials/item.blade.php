{{-- Bir kiranın yenilemesi, tavanı ve denemesi (ADR 0085). $item: Rents::of. --}}
@use('App\Domain\Money\Currency')
@use('App\Domain\Money\Money')
@use('App\Domain\Rent\RentCap')
@use('App\Http\Requests\Web\TryRentForm')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    ['rent' => $rent, 'rule' => $rule] = $item;
    $name = $rule->description ?: ($rule->category->name ?? '—');
    $bag = TryRentForm::bag($rent->id);
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $percent = fn (int $rate) => ($rate < 0 ? '−' : '').MarketRateText::change($rate, $locale);
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $month = fn (string $m) => \Carbon\CarbonImmutable::parse($m.'-01')->locale($locale)->translatedFormat('F Y');
    $estimate = $item['rate_kind'] === 'estimate';
    $over = ($item['over'] ?? 0) > 0;
    $inUse = $item['asked'] === $rule->amount->minor;
@endphp
<section id="{{ $bag }}" aria-labelledby="{{ $bag }}-baslik" class="rounded-[4px] border border-rule bg-sheet p-4">
    <h2 id="{{ $bag }}-baslik" class="flex flex-wrap items-baseline gap-2 font-serif text-lg font-semibold break-words text-ink">{{ $name }} <x-ui.tag class="font-sans">{{ __($item['tenant'] ? 'rent.tenant' : 'rent.landlord') }}</x-ui.tag></h2>
    <p class="figures mt-1 text-xs text-ink-3">{{ __('rent.since', ['date' => $day($rent->started_on)]) }}</p>

    @if ($rule->currency !== 'TRY')
        <p class="mt-3 text-sm text-ink-2">{{ __('rent.foreign') }}</p>
    @else
        <p class="figures mt-3 text-sm text-ink-2">{{ __('rent.capOn', ['date' => $day($item['renews_on'])]) }}</p>
        @if ($item['cap'] !== null)
            <p class="figures font-serif text-2xl font-semibold break-words text-ink">{{ $money($item['cap']) }}</p>
            <p class="figures mt-1 text-sm text-ink-2">{{ __($item['renewed'] || $rent->isRaisedFor($item['renews_on']) ? 'rent.capTextRenewed' : 'rent.capText', ['current' => $money($item['current']), 'rate' => $percent($item['rate']), 'increase' => $money($item['cap'] - $item['current'])]) }}</p>
        @endif
        <p class="mt-1 text-sm text-ink-3">{{ __('rent.'.$item['rate_kind'], ['month' => $month($item['rate_month']), 'needed' => $month($item['renews_on']->startOfMonth()->subMonth()->format('Y-m'))]) }}</p>

        @if ($item['asked'] !== null)
            <div @class(['figures mt-4 rounded-[3px] border p-3 text-sm', 'border-danger' => $over, 'border-rule' => ! $over])>
                <p class="text-ink">{{ __('rent.new', ['amount' => $money($item['asked']), 'rate' => $percent($item['raise']), 'yearly' => $money($item['yearly'])]) }}</p>
                @if ($item['over'] !== null)
                    <p @class(['mt-1 font-medium', 'text-danger' => $over, 'text-ink' => ! $over])>{{ __('rent.'.($over ? 'over' : 'within').($estimate ? 'Estimate' : ''), ['amount' => $money(max(0, $item['over']))]) }}</p>
                @endif
                @if ($inUse)
                    <p class="mt-2 text-ink-2">{{ __('rent.apply.inUse') }}</p>
                @elseif (! $item['can_raise'])
                    @if ($item['wait_for'] !== null)
                        <p class="mt-2 text-ink-2">{{ __('rent.apply.wait', ['date' => $day($item['wait_for'])]) }}</p>
                    @endif
                @elseif ($masked)
                    <p class="mt-2 text-ink-2">{{ __('rent.apply.masked') }}</p>
                @else
                    {{-- Tutar formla gider: onaylanan, ekranda görülendir. --}}
                    <form method="POST" action="{{ route('rent.raise', $rent->id) }}" class="mt-3" x-data="confirmSubmit" data-confirm="{{ __('rent.apply.confirm', ['date' => $day($rule->next_run_on), 'amount' => $money($item['asked'])]) }}" x-on:submit="check">
                        @csrf @method('PUT')
                        <input type="hidden" name="amount" value="{{ Money::ofMinor($item['asked'], Currency::TRY)->toDecimal() }}">
                        <x-ui.button>{{ __('rent.apply.submit') }}</x-ui.button>
                    </form>
                    <p class="figures mt-2 text-ink-3">{{ __('rent.apply.hint', ['date' => $day($rule->next_run_on)]) }}</p>
                @endif
                @foreach ($errors->getBag($bag)->get('amount') as $message)
                    <p class="mt-2 text-danger" role="alert">{{ $message }}</p>
                @endforeach
            </div>
        @endif

        @if ($item['years'] >= RentCap::COURT_YEARS)
            <p class="mt-3 text-sm text-ink-2">{{ __('rent.court', ['years' => $item['years']]) }}</p>
        @endif
        @if ($item['notice_by'] !== null)
            <p class="figures mt-3 text-sm text-ink-2">{{ __('rent.notice', ['date' => $day($item['notice_by'])]) }}</p>
        @endif
        @if ($item['renewed'])
            <p class="figures mt-3 text-sm text-ink-2">{{ __('rent.next', ['date' => $day($item['next_on'])]) }}</p>
        @endif

        <form method="POST" action="{{ route('rent.try', $rent->id) }}" class="mt-4 border-t border-rule pt-4" aria-labelledby="{{ $bag }}-dene">
            @csrf
            <input type="hidden" name="_form" value="{{ $bag }}">
            <h3 id="{{ $bag }}-dene" class="text-sm font-medium text-ink">{{ __('rent.try.title') }}</h3>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-ui.field name="asked" :id="'asked-'.$rent->id" :bag="$bag" :form="$bag" :label="__('rent.try.asked')" :value="$masked || $item['asked'] === null ? null : MoneyInput::value($item['asked'])" inputmode="decimal" autocomplete="off" />
                <x-ui.field name="rent" :id="'rent-'.$rent->id" :bag="$bag" :form="$bag" :label="__('rent.try.rent')" :hint="__('rent.try.rentHint')" :value="$masked || $item['typed'] === null ? null : MoneyInput::value($item['typed'])" inputmode="decimal" autocomplete="off" />
                @if ($item['rate_kind'] !== 'official')
                    <x-ui.field name="rate" :id="'rate-'.$rent->id" :bag="$bag" :form="$bag" :label="__('rent.try.rate')" :hint="__('rent.try.rateHint')" :value="$item['rate_kind'] === 'typed' ? MoneyInput::value($item['rate']) : null" inputmode="decimal" autocomplete="off" />
                @endif
            </div>
            <x-ui.button variant="quiet" class="mt-3">{{ __('rent.try.submit') }}</x-ui.button>
        </form>
    @endif

    <form method="POST" action="{{ route('rent.destroy', $rent->id) }}" class="mt-3" x-data="confirmSubmit" data-confirm="{{ __('rent.confirmRemove') }}" x-on:submit="check">
        @csrf @method('DELETE')
        <x-ui.button variant="link">{{ __('rent.remove') }}<span class="sr-only">: {{ $name }}</span></x-ui.button>
    </form>
</section>

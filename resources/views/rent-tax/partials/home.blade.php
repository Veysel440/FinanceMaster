{{-- Bir evin yıllık kirası ve elle yazma formu (ADR 0091). $item: RentTaxReport::of()['homes'][]. --}}
@use('App\Http\Requests\Web\SaveRentTotalForm')
@use('App\View\MoneyInput')
@php
    ['home' => $home, 'typed' => $typed, 'recorded' => $recorded, 'count' => $count] = $item;
    $bag = SaveRentTotalForm::bag($home->id);
    $total = $typed ?? $recorded;
@endphp
<li id="{{ $bag }}" class="rounded-[4px] border border-rule bg-sheet p-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h3 class="min-w-0 font-medium break-words text-ink">{{ $home->name }}</h3>
        <p class="figures text-ink">{{ $money($item['mine']) }}</p>
    </div>
    <p class="figures mt-1 text-sm text-ink-3">
        @if ($typed !== null)
            {{ $count > 0 && $recorded !== $typed ? __('rentTax.home.typedOver', ['amount' => $money($recorded)]) : __('rentTax.home.typed') }}
        @elseif ($count > 0)
            {{ trans_choice('rentTax.home.records', $count, ['count' => $count]) }}
        @else
            {{ __($home->source() === '' ? 'rentTax.home.noSource' : 'rentTax.home.noRecords') }}
        @endif
        @if ($home->share_part !== $home->share_whole)
            {{ __('rentTax.home.share', ['total' => $money($total), 'share' => $home->share_part.'/'.$home->share_whole]) }}
        @endif
    </p>
    @if ($item['foreign'])
        <p class="mt-2 text-sm text-ink-2">{{ __('rentTax.home.foreign') }}</p>
    @endif

    <details class="mt-3" @if ($errors->getBag($bag)->any()) open @endif>
        <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('rentTax.total.summary') }}<span class="sr-only">: {{ $home->name }}</span></summary>
        @if ($masked)
            {{-- Gizli tutar forma yazılamaz; boş form kayıtlı toplamı silerdi. --}}
            <p class="mt-3 text-sm text-ink-2">{{ __('rentTax.total.masked') }}</p>
        @else
        <form method="POST" action="{{ route('rent-tax.homes.total', $home->id) }}" class="mt-3 space-y-3">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="{{ $bag }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <x-ui.field name="total" :id="'toplam-'.$home->id" :bag="$bag" :form="$bag" :label="__('rentTax.total.field', ['year' => $year])" :hint="__('rentTax.total.hint')" :value="$typed === null ? null : MoneyInput::value($typed)" inputmode="decimal" autocomplete="off" />
            <x-ui.button variant="quiet">{{ __('rentTax.total.save') }}</x-ui.button>
        </form>
        @endif
    </details>

    <div class="mt-3 flex flex-wrap items-center gap-3">
        <x-ui.button variant="link" :href="route('rent-tax.index', ['yil' => $year, 'duzenle' => $home->id]).'#ev-baslik'">{{ __('rentTax.home.edit') }}<span class="sr-only">: {{ $home->name }}</span></x-ui.button>
        <form method="POST" action="{{ route('rent-tax.homes.destroy', $home->id) }}" x-data="confirmSubmit" data-confirm="{{ __('rentTax.home.confirmDelete') }}" x-on:submit="check">
            @csrf @method('DELETE')
            <input type="hidden" name="year" value="{{ $year }}">
            <x-ui.button variant="danger">{{ __('rentTax.home.delete') }}<span class="sr-only">: {{ $home->name }}</span></x-ui.button>
        </form>
    </div>
</li>

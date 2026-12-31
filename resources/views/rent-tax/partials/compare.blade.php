{{-- Götürü ve gerçek gider yan yana (ADR 0092). $report, $money. --}}
@use('App\Domain\Rent\RentTax')
@php ['estimate' => $lump, 'real' => $real] = $report; @endphp
<table class="figures w-full text-sm">
    <caption class="sr-only">{{ __('rentTax.compare.title') }}</caption>
    <thead>
        <tr class="border-b border-rule text-ink-3">
            <th scope="col" class="py-2 pr-2 text-left font-medium"><span class="sr-only">{{ __('rentTax.compare.row') }}</span></th>
            <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('rentTax.compare.lump') }}</th>
            <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('rentTax.compare.real') }}</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-rule">
        @foreach (['expense', 'base', 'tax'] as $key)
            <tr>
                <th scope="row" class="py-2 pr-2 text-left font-normal text-ink-2">{{ __('rentTax.compare.'.$key) }}</th>
                <td class="py-2 pl-2 text-right text-ink">{{ $money($lump[$key]) }}</td>
                <td class="py-2 pl-2 text-right text-ink">{{ $money($real[$key]) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

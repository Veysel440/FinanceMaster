{{-- Dakikada bir kendini yenileyen fiyatlar (Alpine: liveRates). JavaScript yoksa son fiyat durur. --}}
@props(['rates', 'variant'])
<div x-data="liveRates" data-url="{{ route('rates.fragment', ['variant' => $variant, 'locale' => app()->getLocale()]) }}" {{ $attributes }}>
    <x-rates.prices :rates="$rates" :variant="$variant" />
</div>

{{--
    Dakikada bir kendini yenileyen fiyatlar (Alpine: liveRates). Fiyat gecikmişse
    sayfa açılır açılmaz yenilenir. JavaScript yoksa son fiyat durur.
--}}
@props(['rates', 'variant'])
@php($overdue = \App\View\MarketRateText::isOverdue($rates))
<div x-data="liveRates" data-url="{{ route('rates.fragment', ['variant' => $variant, 'locale' => app()->getLocale()]) }}" @if ($overdue) data-overdue @endif {{ $attributes }}>
    <x-rates.prices :rates="$rates" :variant="$variant" :pending="$overdue" />
</div>

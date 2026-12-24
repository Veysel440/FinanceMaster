{{--
    Tutar. Gider "−", gelir "+" ile yazılır; renk yalnızca yardımcıdır, anlam
    işaretle ve ekran okuyucu metniyle taşınır. Gizlilik modunda rakamlar
    sayfaya hiç yazılmaz. Eksi gider geri alınan paradır (ADR 0071): "+" ile
    yazılır, çift eksi oluşmaz.
--}}
@props(['minor', 'currency', 'kind' => null])
@php
    $refund = $kind === 'expense' && $minor < 0;
    $sign = $kind === 'income' || $refund ? '+' : ($kind === 'expense' ? '−' : '');
@endphp
<span {{ $attributes->class(['figures whitespace-nowrap', 'text-income' => $kind === 'income', 'text-ink' => $kind !== 'income']) }}>@if ($sign)<span aria-hidden="true">{{ $sign }}</span>@endif{{ \App\View\MoneyFormatter::format((int) $minor, $currency, app()->getLocale(), \App\View\Privacy::enabled(), absolute: $kind !== null) }}@if ($kind)<span class="sr-only">{{ __('common.amount.'.($refund ? 'refund' : $kind)) }}</span>@endif</span>

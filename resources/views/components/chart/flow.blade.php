{{-- Aylık gelir ve gider sütunları. months: [['month' (Carbon), 'income', 'expense']], kuruş. Gizlilik modunda çağrılmaz. --}}
@use('App\View\ChartScale')
@use('App\View\MoneyFormatter')
@props(['months', 'currency', 'label', 'height' => 'h-48', 'described' => false])
@php
    $locale = app()->getLocale();
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale);
    $series = [
        ['label' => __('web.reports.income'), 'key' => 'size-2.5 rounded-[2px] bg-chart-in'],
        ['label' => __('web.reports.expense'), 'key' => 'size-2.5 rounded-[2px] bg-chart-out'],
    ];
    $items = array_map(fn (array $m) => [
        'label' => $m['month']->locale($locale)->translatedFormat('M'),
        'title' => $m['month']->locale($locale)->translatedFormat('F Y'),
        'bars' => [[[$m['income'], 'bg-chart-in']], [[$m['expense'], 'bg-chart-out']]],
        'values' => [$money($m['income']), $money($m['expense'])],
    ], $months);
    $scale = ChartScale::of(...array_column($months, 'income'), ...array_column($months, 'expense'));
@endphp
<div {{ $attributes }}>
    <x-chart.columns :$scale :$label :$series :$items :$height :$described :tick="fn (int $v) => MoneyFormatter::compact($v, $currency, $locale)" />
    <x-chart.legend :$series class="mt-3" />
</div>

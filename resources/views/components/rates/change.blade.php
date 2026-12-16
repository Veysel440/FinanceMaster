@props(['points', 'cover' => false])
@if ($points === null)
    <span aria-hidden="true">—</span><span class="sr-only">{{ __('rates.change.unknown') }}</span>
@else
    @php
        $text = \App\View\MarketRateText::change($points, app()->getLocale());
        $direction = $points > 0 ? 'up' : ($points < 0 ? 'down' : 'flat');
    @endphp
    <span @class(['figures whitespace-nowrap', 'text-cloth-ink' => $cover, 'text-income' => ! $cover && $points > 0, 'text-danger' => ! $cover && $points < 0, 'text-ink-2' => ! $cover && $points === 0])><span aria-hidden="true">{{ ['up' => '▲', 'down' => '▼', 'flat' => '='][$direction] }} {{ $text }}</span><span class="sr-only">{{ __('rates.change.'.$direction, ['value' => $text]) }}</span></span>
@endif

{{-- Bitiş tahmini cümlesi. $f: GoalForecast::of sonucu. --}}
@switch($f['state'])
    @case('ok')
        {{ __('web.goals.forecast.ok', ['month' => $f['finish']->locale(app()->getLocale())->translatedFormat('F Y')]) }}
        @if ($f['slack'] > 0)
            <span class="text-income">{{ trans_choice('web.goals.forecast.early', $f['slack'], ['count' => $f['slack']]) }}</span>
        @elseif ($f['slack'] < 0)
            <span class="text-danger">{{ trans_choice('web.goals.forecast.late', -$f['slack'], ['count' => -$f['slack']]) }}</span>
        @else
            {{ __('web.goals.forecast.onTime') }}
        @endif
        @break
    @case('none')
        {{ __('web.goals.forecast.none') }}
        @break
    @case('too_long')
        <span class="text-danger">{{ __('web.goals.forecast.tooLong') }}</span>
        @break
@endswitch

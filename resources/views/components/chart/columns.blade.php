{{--
    Sütun grafiği. items: [['label' (kısa ad), 'title', 'bars' (yan yana sütunlar; her biri üst üste
    [değer, renk sınıfı] parçaları), 'values' (seri sırasıyla metin), 'dots' (isteğe bağlı)]].
    described: yanında tablo olmayan grafikte değerler ekran okuyucuya liste olarak yazılır.
--}}
@use('App\View\ChartScale')
@props(['scale', 'label', 'series', 'items', 'tick' => null, 'height' => 'h-48', 'described' => false])
@php
    $count = count($items);
    $points = [];
    foreach ($items as $i => $item) {
        $points[] = ['x' => ChartScale::center($i, $count), 'title' => $item['title'], 'values' => $item['values'], 'dots' => $item['dots'] ?? []];
    }
@endphp
<x-chart.plot :$scale :$label :$series :$points :$tick :$height :columns="$count" {{ $attributes }}>
    <div class="absolute inset-0 flex" aria-hidden="true">
        @foreach ($items as $item)
            <div class="flex h-full min-w-0 flex-1 justify-center gap-0.5 px-px sm:px-1" style="--i: {{ $loop->index }}">
                @foreach ($item['bars'] as $parts)
                    <div class="relative h-full max-w-6 min-w-0 flex-1">
                        @foreach ($scale->stack($parts) as $bar)
                            <span @class(['absolute inset-x-0', $bar['color'], $bar['up'] ? 'grow-up' : 'grow-down',
                                'rounded-t-[4px]' => $bar['up'] && $bar['outer'], 'rounded-b-[4px]' => ! $bar['up'] && $bar['outer'], 'border-t-2 border-sheet' => $bar['up'] && ! $bar['outer']])
                                style="bottom: {{ $bar['bottom'] / 10 }}%; height: {{ $bar['height'] / 10 }}%"></span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
    {{ $slot }}
    @if ($described)
        <ol class="sr-only">
            @foreach ($items as $item)
                <li>{{ $item['title'] }}: @foreach ($item['values'] as $k => $value){{ $series[$k]['label'] }} {{ $value }}@if (! $loop->last), @endif @endforeach</li>
            @endforeach
        </ol>
    @endif
    <x-slot:axis>
        {{-- Çok sütunda ve telefonda aralıklı yazılır; son ay hep görünür. --}}
        <div class="col-start-2 mt-2 flex text-[0.65rem] whitespace-nowrap text-ink-3" aria-hidden="true">
            @foreach ($items as $item)
                <span @class(['flex min-w-0 flex-1 justify-center', 'max-sm:nth-last-[even]:invisible' => $count > 8 && $count <= 14, 'invisible' => $count > 14 && $loop->index % 6 !== 0])>{{ $item['label'] }}</span>
            @endforeach
        </div>
    </x-slot:axis>
</x-chart.plot>

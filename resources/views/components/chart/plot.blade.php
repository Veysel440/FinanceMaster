{{--
    Grafik alanı (ADR 0079): kılavuz çizgileri, eksen tutarları, işaretler ($slot), yatay eksen ve
    değer kutusu. Çizim sunucudadır; JavaScript (Alpine: chart) yalnızca değer kutusunu açar.
    series: [['label', 'key' (renk anahtarı sınıfı), 'dot' (nokta rengi, isteğe bağlı)]]
    points: [['x' (binde), 'title', 'values' (seri sırasıyla metin), 'dots' (binde y), 'notes' [[ad, tutar]]]]
    labels: [[binde x, metin]]. Sütunlarda $labels boş kalır, adları sütun bileşeni yazar.
--}}
@props(['scale', 'label', 'series', 'points', 'tick' => null, 'labels' => [], 'columns' => null, 'height' => 'h-56'])
@php($data = json_encode(['series' => $series, 'points' => $points], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
<div {{ $attributes->class('grid grid-cols-[auto_minmax(0,1fr)] gap-x-2.5 pt-2') }}>
    <div class="figures grid text-right text-[0.68rem] leading-none text-ink-3 {{ $height }}" aria-hidden="true">
        @if ($tick)
            @foreach ($scale->ticks as $value)
                <span class="relative col-start-1 row-start-1 h-0 whitespace-nowrap" style="top: {{ $scale->y($value) / 10 }}%"><span class="block -translate-y-1/2">{{ $tick($value) }}</span></span>
            @endforeach
        @endif
    </div>
    <div x-data="chart" data-chart="{{ $data }}" role="group" aria-label="{{ $label }}" aria-description="{{ __('web.chart.hint') }}"
        x-on:pointermove="move" x-on:pointerdown="move" x-on:pointerleave="leave" x-on:focus="focus" x-on:blur="hide" x-on:keydown="key"
        class="reveal relative touch-pan-y rounded-[2px] outline-offset-4 {{ $height }}">
        @foreach ($scale->ticks as $value)
            <span @class(['absolute inset-x-0 h-px', 'bg-ink-3/70' => $value === 0, 'bg-rule' => $value !== 0]) style="top: {{ $scale->y($value) / 10 }}%" aria-hidden="true"></span>
        @endforeach
        <span x-ref="rule" hidden aria-hidden="true" @class(['pointer-events-none absolute inset-y-0 -translate-x-1/2', 'w-px bg-ink-3' => $columns === null, 'rounded-[3px] bg-ink/6' => $columns !== null]) @if ($columns) style="width: {{ 100 / $columns }}%" @endif></span>
        {{ $slot }}
        @foreach ($series as $s)
            <span data-dot hidden aria-hidden="true" class="pointer-events-none absolute size-2.5 -translate-1/2 rounded-full ring-2 ring-sheet {{ $s['dot'] ?? '' }}"></span>
        @endforeach
        <div x-ref="tip" hidden role="status" class="chart-tip figures pointer-events-none absolute top-0 z-20 w-max max-w-[min(19rem,100%)] rounded-[4px] border border-rule-strong bg-sheet px-3 py-2 text-xs text-ink-2 shadow-[0_8px_24px_-12px_rgb(0_0_0/0.45)]"></div>
    </div>
    @if ($labels !== [])
        <div class="relative col-start-2 mt-2 h-4 text-[0.7rem] whitespace-nowrap text-ink-3" aria-hidden="true">
            @foreach ($labels as [$x, $text])
                <span class="absolute" style="left: {{ $x / 10 }}%; transform: translateX(-{{ $x / 10 }}%)">{{ $text }}</span>
            @endforeach
        </div>
    @endif
    {{ $axis ?? '' }}
</div>

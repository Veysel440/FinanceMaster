{{-- Grafik açıklaması: renk anahtarı ve adı. $series, chart.plot ile aynı dizidir. --}}
@props(['series'])
<p {{ $attributes->class('flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-2') }}>
    @foreach ($series as $s)
        <span class="flex items-center gap-1.5"><span class="shrink-0 {{ $s['key'] }}" aria-hidden="true"></span>{{ $s['label'] }}</span>
    @endforeach
</p>

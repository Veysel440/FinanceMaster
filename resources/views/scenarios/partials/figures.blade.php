{{-- Senaryo listesindeki bir satırın rakamları: $r (sonuç), $diff (plana göre fark ya da null), $money, $date. --}}
<dl class="figures mt-2 grid grid-cols-1 gap-x-4 gap-y-1 text-sm sm:grid-cols-3">
    <div class="flex items-baseline justify-between gap-2 sm:block">
        <dt class="text-xs text-ink-3">{{ __('scenarios.result.end') }}</dt>
        <dd class="text-ink">{{ $money($r['end_minor']) }}</dd>
    </div>
    <div class="flex items-baseline justify-between gap-2 sm:block">
        <dt class="text-xs text-ink-3">{{ __('scenarios.result.lowest') }}</dt>
        <dd @class(['text-right sm:text-left', 'text-danger' => $r['lowest']['minor'] < 0, 'text-ink' => $r['lowest']['minor'] >= 0])>{{ $money($r['lowest']['minor']) }} <span class="text-xs text-ink-3 sm:block">{{ $date($r['lowest']['date']) }}</span></dd>
    </div>
    @if ($diff !== null)
        <div class="flex items-baseline justify-between gap-2 sm:block">
            <dt class="text-xs text-ink-3">{{ __('scenarios.result.diff') }}</dt>
            <dd class="text-ink">{{ $diff > 0 ? '+' : '' }}{{ $money($diff) }}</dd>
        </div>
    @endif
</dl>

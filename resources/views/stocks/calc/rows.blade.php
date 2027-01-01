{{-- Ad, değer ve varsa açıklama satırları. --}}
<dl class="figures divide-y divide-rule rounded-[4px] border border-rule bg-sheet">
    @foreach ($rows as [$label, $value, $extra, $tone])
        <div class="flex items-baseline justify-between gap-3 px-4 py-3">
            <dt class="text-sm text-ink-2">{{ $label }}</dt>
            <dd class="text-right font-semibold {{ $tone }}">{{ $value }}@if ($extra) <span class="block text-sm font-normal text-ink-2">{{ $extra }}</span>@endif</dd>
        </div>
    @endforeach
</dl>

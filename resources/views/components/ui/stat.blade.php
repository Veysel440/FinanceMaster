{{-- Özet kutusu: etiket, büyük değer, kısa açıklama. --}}
@props(['label', 'value', 'note' => null, 'tone' => 'plain'])
<div {{ $attributes->class(['stat-tile rounded-[4px] border p-4', 'border-rule bg-sheet' => $tone === 'plain', 'border-accent bg-accent/5' => $tone === 'accent', 'border-danger bg-danger-wash' => $tone === 'danger']) }}>
    <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ $label }}</dt>
    <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $value }}</dd>
    @if ($note !== null)
        <dd class="mt-0.5 text-xs text-ink-2">{{ $note }}</dd>
    @endif
</div>

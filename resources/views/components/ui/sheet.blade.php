{{-- Defter yaprağı: başlıklı bölüm. --}}
@props(['title' => null, 'id' => null])
<section @if ($id) id="{{ $id }}" aria-labelledby="{{ $id }}-baslik" @endif {{ $attributes->class('rounded-[4px] border border-rule bg-sheet') }}>
    @if ($title)
        <div class="flex items-baseline justify-between gap-3 border-b border-rule px-4 py-3">
            <h2 @if ($id) id="{{ $id }}-baslik" @endif class="font-serif text-lg font-semibold text-ink">{{ $title }}</h2>
            {{ $aside ?? '' }}
        </div>
    @endif
    {{ $slot }}
</section>

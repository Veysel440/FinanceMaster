@props(['title', 'note' => null, 'noteClass' => ''])
<header class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-ink pb-3">
    <div>
        <h1 class="font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] text-ink sm:text-[2.5rem]">{{ $title }}</h1>
        @if ($note)
            <p class="mt-1 max-w-[60ch] text-sm text-ink-2 {{ $noteClass }}">{{ $note }}</p>
        @endif
    </div>
    {{ $action ?? '' }}
</header>

{{-- Dil anahtarı: JavaScript olmadan da çalışan küçük bir form. --}}
<form method="POST" action="{{ route('locale.update') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5 text-ink-2" role="radiogroup" aria-label="{{ __('common.language.label') }}">
    @csrf
    @foreach (\App\Http\Middleware\ResolveLocale::SUPPORTED as $value)
        <button
            type="submit"
            name="locale"
            value="{{ $value }}"
            role="radio"
            aria-checked="{{ app()->getLocale() === $value ? 'true' : 'false' }}"
            title="{{ __('common.language.'.$value) }}"
            lang="{{ $value }}"
            @class([
                'inline-flex h-7 min-w-8 items-center justify-center rounded-[2px] px-1.5 text-xs font-semibold transition-colors',
                'bg-paper-2 text-ink' => app()->getLocale() === $value,
                'hover:text-current' => app()->getLocale() !== $value,
            ])
        >
            <span aria-hidden="true">{{ strtoupper($value) }}</span>
            <span class="sr-only">{{ __('common.language.'.$value) }}</span>
        </button>
    @endforeach
</form>

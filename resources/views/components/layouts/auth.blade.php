{{--
    Giriş ve kayıt sayfaları: solda defter kapağı (cilt bezi, etiket), sağda
    kâğıt üzerinde form. Mobilde kapak üstte ince bir şerit olur.
--}}
@props(['title', 'rates' => []])
<x-layouts.base :title="$title">
    <div class="grid grid-cols-1 min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <aside class="relative flex flex-col justify-between overflow-hidden bg-cloth px-6 py-6 text-cloth-ink lg:px-12 lg:py-12">
            <div class="pointer-events-none absolute inset-3 rounded-[6px] border border-dashed border-cloth-ink/20 lg:inset-6" aria-hidden="true"></div>
            <p class="relative font-serif text-xl font-semibold">{{ __('common.brand') }}</p>
            <div class="relative hidden max-w-sm self-center border-2 border-cloth-ink/70 px-8 py-7 text-center lg:block">
                <div class="border-y border-cloth-ink/40 py-4">
                    <p class="font-serif text-[2rem] leading-tight font-semibold">{{ __('auth.layout.coverTitle') }}</p>
                    <p class="mt-2 text-sm text-cloth-muted">{{ __('auth.layout.coverSubtitle') }}</p>
                </div>
            </div>
            @if ($rates !== [])
                <x-rates.live :rates="$rates" variant="cover" class="relative mt-4 w-full max-w-sm lg:mt-0 lg:self-center" />
            @endif
            <p class="relative hidden max-w-[36ch] text-sm text-cloth-muted lg:block">{{ __('auth.layout.tagline') }}</p>
        </aside>

        <main id="icerik" class="relative flex items-start justify-center bg-paper px-5 pt-16 pb-10 sm:items-center sm:py-10 lg:px-12">
            <div class="absolute top-4 right-4 lg:top-6 lg:right-6">
                @include('partials.language-switch')
            </div>
            <div class="settle w-full max-w-sm">
                <h1 class="border-b border-ink pb-2 font-serif text-[2rem] font-semibold tracking-[-0.01em]">{{ $title }}</h1>
                <div class="mt-6">
                    @if (session('status'))
                        <x-ui.alert tone="good" class="mb-4">{{ session('status') }}</x-ui.alert>
                    @endif
                    {{ $slot }}
                </div>
                <p class="mt-10 text-xs text-ink-3">
                    <a href="{{ url('/gizlilik') }}" class="underline underline-offset-2 hover:text-ink">{{ __('privacy.link') }}</a>
                </p>
            </div>
        </main>
    </div>
</x-layouts.base>

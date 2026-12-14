{{--
    Hata sayfaları: kâğıt zeminde tek bir defter sayfası. Veritabanı ya da oturum
    çalışmıyor olabilir (500, 503); bu yüzden kullanıcıya dayanmaz. Bağlantı ana
    sayfaya gider; oturumu olmayan ziyaretçi oradan girişe yönlenir.
--}}
@props(['status', 'title', 'body'])
<x-layouts.base :title="$title">
    <main id="icerik" class="flex min-h-dvh items-center justify-center px-6 py-16">
        <div class="settle w-full max-w-md">
            <p class="figures font-serif text-[4.5rem] leading-none font-semibold text-accent" aria-hidden="true">{{ $status }}</p>
            <h1 class="mt-4 border-b border-ink pb-3 font-serif text-3xl font-semibold tracking-[-0.01em] text-ink">{{ $title }}</h1>
            <p class="mt-4 text-ink-2">{{ $body }}</p>
            <p class="mt-8"><x-ui.button :href="url('/')" variant="quiet">{{ __('web.errors.home') }}</x-ui.button></p>
        </div>
    </main>
</x-layouts.base>

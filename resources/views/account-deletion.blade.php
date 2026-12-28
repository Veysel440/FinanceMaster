{{--
    Hesap silme adımları: oturum açmadan okunur. Uygulama mağazaları, hesap açılan
    uygulamalar için silmenin web'den de yapılabildiği herkese açık bir adres ister
    (docs/magazaya-cikis.md). Silme işleminin kendisi Profil sayfasındadır.
--}}
@php
    $facts = ['days' => (int) config('accounts.deletion_grace_days'), 'months' => (int) config('backup.keep.monthly')];
    $sections = ['web' => 'ol', 'phone' => 'ol', 'deleted' => 'ul', 'kept' => 'ul'];
@endphp
<x-layouts.base :title="__('accountDeletion.title')">
    <div class="min-h-screen bg-paper text-ink">
        <header class="border-b border-rule">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-4">
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="font-serif text-lg font-semibold hover:text-accent">{{ __('common.brand') }}</a>
                @include('partials.language-switch')
            </div>
        </header>

        <main id="icerik">
            <article class="mx-auto max-w-3xl px-5 py-10 sm:py-14">
                <h1 class="border-b border-ink pb-2 font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] sm:text-[2.5rem]">{{ __('accountDeletion.title') }}</h1>
                <p class="mt-6 max-w-[68ch] text-[1.05rem] leading-relaxed text-ink-2">{{ __('accountDeletion.intro', $facts) }}</p>
                <p class="mt-6"><x-ui.button :href="route('profile.show').'#veriler'">{{ __('accountDeletion.start') }}</x-ui.button></p>

                @foreach ($sections as $key => $list)
                    <section aria-labelledby="{{ $key }}-baslik" class="mt-10">
                        <h2 id="{{ $key }}-baslik" class="font-serif text-xl font-semibold">{{ __('accountDeletion.'.$key.'.title') }}</h2>
                        <{{ $list }} class="mt-3 max-w-[68ch] {{ $list === 'ol' ? 'list-decimal' : 'list-disc' }} space-y-2 pl-5 leading-relaxed text-ink-2 marker:text-ink-3">
                            @foreach ((array) __('accountDeletion.'.$key.'.items', $facts) as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </{{ $list }}>
                    </section>
                @endforeach

                <section aria-labelledby="contact-baslik" class="mt-10">
                    <h2 id="contact-baslik" class="font-serif text-xl font-semibold">{{ __('accountDeletion.help.title') }}</h2>
                    <p class="mt-3 max-w-[68ch] leading-relaxed text-ink-2">{{ __('accountDeletion.help.body') }}</p>
                    @include('partials.privacy-contact')
                </section>

                <p class="mt-12 border-t border-rule pt-6 text-sm">
                    <a href="{{ route('privacy') }}" class="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{{ __('privacy.link') }}</a>
                </p>
            </article>
        </main>
    </div>
</x-layouts.base>

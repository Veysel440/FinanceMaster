{{--
    KVKK aydınlatma metni: oturum açmadan okunur, metin dil dosyasındadır
    (resources/lang/*/privacy.php) ve koddaki saklama süreleriyle uyumlu
    tutulmalıdır. İletişim adresi config('app.privacy_contact'); geçerli bir
    e-posta değilse gösterilmez.
--}}
@php
    $sections = ['collect', 'purpose', 'retention', 'sharing', 'cookies', 'security', 'rights'];
    $contact = trim((string) config('app.privacy_contact'));
    $contact = preg_match('/^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/', $contact) === 1 ? $contact : null;
    // Metindeki süreler koddaki ve ayarlardaki değerlerdir; elle güncellenmez.
    $facts = [
        'days' => (int) config('accounts.deletion_grace_days'),
        'months' => (int) config('backup.keep.monthly'),
        'read' => \App\Console\Commands\PruneData::READ_NOTIFICATION_DAYS,
        'unread' => \App\Console\Commands\PruneData::UNREAD_NOTIFICATION_DAYS,
        'temp' => (int) config('imports.temp_max_age_minutes') + 10,
        'session' => (int) config('session.lifetime'),
    ];
    $home = auth()->check() ? route('dashboard') : route('login');
@endphp
<x-layouts.base :title="__('privacy.metaTitle')">
    <div class="min-h-screen bg-paper text-ink">
        <header class="border-b border-rule">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-4">
                <a href="{{ $home }}" class="font-serif text-lg font-semibold hover:text-accent">{{ __('common.brand') }}</a>
                @include('partials.language-switch')
            </div>
        </header>

        <main id="icerik">
            <article class="mx-auto max-w-3xl px-5 py-10 sm:py-14">
                <h1 class="border-b border-ink pb-2 font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] sm:text-[2.5rem]">{{ __('privacy.title') }}</h1>
                <p class="mt-2 text-sm text-ink-3">{{ __('privacy.updated') }}</p>
                <p class="mt-6 max-w-[68ch] text-[1.05rem] leading-relaxed text-ink-2">{{ __('privacy.intro') }}</p>

                <nav aria-labelledby="gizlilik-icindekiler" class="mt-8 rounded-[3px] border border-rule p-4">
                    <h2 id="gizlilik-icindekiler" class="text-xs font-semibold tracking-wide text-ink-3 uppercase">{{ __('privacy.toc') }}</h2>
                    <ol class="mt-2 grid grid-cols-1 gap-1 text-sm sm:grid-cols-2">
                        @foreach ($sections as $i => $key)
                            <li><a href="#{{ $key }}" class="text-accent underline-offset-2 hover:underline"><span class="tabular-nums">{{ $i + 1 }}.</span> {{ __('privacy.sections.'.$key.'.title') }}</a></li>
                        @endforeach
                        <li><a href="#contact" class="text-accent underline-offset-2 hover:underline"><span class="tabular-nums">{{ count($sections) + 1 }}.</span> {{ __('privacy.contact.title') }}</a></li>
                    </ol>
                </nav>

                @foreach ($sections as $i => $key)
                    <section id="{{ $key }}" aria-labelledby="{{ $key }}-baslik" class="mt-10 scroll-mt-6">
                        <h2 id="{{ $key }}-baslik" class="font-serif text-xl font-semibold"><span class="text-ink-3 tabular-nums">{{ $i + 1 }}.</span> {{ __('privacy.sections.'.$key.'.title') }}</h2>
                        <ul class="mt-3 max-w-[68ch] list-disc space-y-2 pl-5 leading-relaxed text-ink-2 marker:text-ink-3">
                            @foreach ((array) __('privacy.sections.'.$key.'.items', $facts) as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach

                <section id="contact" aria-labelledby="contact-baslik" class="mt-10 scroll-mt-6">
                    <h2 id="contact-baslik" class="font-serif text-xl font-semibold"><span class="text-ink-3 tabular-nums">{{ count($sections) + 1 }}.</span> {{ __('privacy.contact.title') }}</h2>
                    <p class="mt-3 max-w-[68ch] leading-relaxed text-ink-2">
                        @if ($contact)
                            {{ __('privacy.contact.withEmail') }}
                            <a href="mailto:{{ $contact }}" class="font-medium text-accent underline underline-offset-2">{{ $contact }}</a>
                        @else
                            {{ __('privacy.contact.withoutEmail') }}
                        @endif
                    </p>
                </section>

                <p class="mt-12 border-t border-rule pt-6 text-sm">
                    <a href="{{ auth()->check() ? route('profile.show') : route('login') }}" class="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{{ __('privacy.back') }}</a>
                </p>
            </article>
        </main>
    </div>
</x-layouts.base>

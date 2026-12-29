{{--
    Profil: güvenlik özeti, hesap bilgileri ve fotoğraf, şifre, iki adımlı
    doğrulama, veri hakları. Her form kendi hata torbasında; aynı adlı alanlar
    (password, code) ayrı kimliklerle.
--}}
@use('App\Services\Insights\AccountSecurity')
@php
    $demo = (bool) $user->is_demo;
    $twoFactorOn = $user->hasTwoFactorEnabled();
    $sec = $security;
    $h2 = 'border-b border-rule pb-2 font-serif text-xl font-semibold text-ink';
    $date = fn ($d) => $d->locale(app()->getLocale())->translatedFormat('j F Y H:i');
@endphp
<x-layouts.app :title="__('profile.header.title')">
    <x-ui.page-header :title="__('profile.header.title')" />

    @error('demo')<x-ui.alert class="mb-6">{{ $message }}</x-ui.alert>@enderror
    @if ($demo)
        <x-ui.alert tone="info" class="mb-6"><strong>{{ __('profile.demo.note') }}.</strong> {{ __('profile.demo.locked') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-10 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="max-w-2xl space-y-12">

            {{-- Hesap bilgileri ve fotoğraf --}}
            <section id="profile" aria-labelledby="profile-baslik" class="scroll-mt-20">
                <h2 id="profile-baslik" class="{{ $h2 }}">{{ __('profile.account.title') }}</h2>

                <div class="mt-5 flex flex-wrap items-center gap-4">
                    @if ($user->profile_photo_url)
                        <img src="{{ $user->profile_photo_url }}" alt="{{ __('web.profile.photoAlt') }}" class="size-16 rounded-full border border-rule object-cover">
                    @else
                        <span class="inline-flex size-16 items-center justify-center rounded-full bg-paper-2 font-serif text-xl text-ink-2" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    @endif
                    @unless ($demo)
                        <form method="POST" action="{{ route('profile.photo.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <label class="text-sm text-ink-2">
                                <span class="sr-only">{{ __('profile.photo.upload') }}</span>
                                <input type="file" name="profile_photo" accept="image/jpeg,image/png" required class="block text-sm text-ink-2 file:mr-3 file:rounded-[3px] file:border file:border-rule-strong file:bg-sheet file:px-3 file:py-1.5 file:text-ink">
                            </label>
                            <x-ui.button type="submit" variant="quiet">{{ __('profile.photo.upload') }}</x-ui.button>
                        </form>
                        @if ($user->profile_photo)
                            <form method="POST" action="{{ route('profile.photo.destroy') }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="quiet">{{ __('profile.photo.remove') }}</x-ui.button>
                            </form>
                        @endif
                    @endunless
                </div>
                <p class="mt-1 text-xs text-ink-3">{{ __('profile.photo.hint') }}</p>
                @if ($errors->photo->any())<p class="mt-1 text-sm text-danger" role="alert">{{ $errors->photo->first() }}</p>@endif

                @if ($user->pending_email)
                    <div class="mt-5 rounded-[4px] border border-accent bg-accent/5 p-4 text-sm">
                        <p class="font-medium text-ink">{{ __('profile.account.pendingTitle') }}</p>
                        <p class="mt-1 text-ink-2">{{ __('profile.account.pending', ['email' => $user->pending_email]) }}</p>
                        <form method="POST" action="{{ route('profile.email.cancel') }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="quiet">{{ __('profile.account.cancelPending') }}</x-ui.button>
                        </form>
                    </div>
                @endif

                <form method="POST" action="{{ route('profile.update') }}" class="mt-6 space-y-4">
                    @csrf
                    @method('PUT')
                    @if ($errors->profile->has('form'))<x-ui.alert>{{ $errors->profile->first('form') }}</x-ui.alert>@endif
                    <x-ui.field name="name" id="profil-ad" bag="profile" :label="__('profile.account.name')" :value="$user->name" maxlength="255" required autocomplete="name" :disabled="$demo" />
                    <x-ui.field name="email" id="profil-eposta" type="email" bag="profile" :label="__('profile.account.email')" :value="$user->email" maxlength="255" required autocomplete="email" :disabled="$demo" />
                    <x-ui.field name="current_password" id="profil-sifre" type="password" bag="profile" :label="__('profile.account.currentPassword').' '.__('profile.account.currentPasswordHint')" autocomplete="current-password" :disabled="$demo" />
                    @unless ($demo)<x-ui.button type="submit">{{ __('profile.account.save') }}</x-ui.button>@endunless
                </form>
            </section>

            {{-- Şifre --}}
            @unless ($demo)
                <section id="sifre" aria-labelledby="sifre-baslik" class="scroll-mt-20">
                    <h2 id="sifre-baslik" class="{{ $h2 }}">{{ __('profile.password.title') }}</h2>
                    <form method="POST" action="{{ route('profile.password') }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PUT')
                        @if ($errors->password->has('form'))<x-ui.alert>{{ $errors->password->first('form') }}</x-ui.alert>@endif
                        <x-ui.field name="current_password" id="sifre-mevcut" type="password" bag="password" :label="__('profile.password.current')" autocomplete="current-password" required />
                        <x-ui.field name="password" id="sifre-yeni" type="password" bag="password" :label="__('profile.password.new')" :hint="__('profile.password.newHint')" autocomplete="new-password" required />
                        <x-ui.field name="password_confirmation" id="sifre-tekrar" type="password" bag="password" :label="__('profile.password.confirm')" autocomplete="new-password" required />
                        <p class="text-xs text-ink-3">{{ __('profile.password.note') }}</p>
                        <x-ui.button type="submit">{{ __('profile.password.submit') }}</x-ui.button>
                    </form>
                </section>

                {{-- İki adımlı doğrulama --}}
                <section id="iki-adim" aria-labelledby="iki-adim-baslik" class="scroll-mt-20">
                    <h2 id="iki-adim-baslik" class="{{ $h2 }} flex items-baseline justify-between">
                        {{ __('profile.twoFactor.title') }}
                        <x-ui.tag :tone="$twoFactorOn ? 'good' : 'plain'">{{ $twoFactorOn ? __('profile.twoFactor.on') : __('profile.twoFactor.off') }}</x-ui.tag>
                    </h2>
                    @if ($errors->twoFactor->any())<x-ui.alert class="mt-4">{{ $errors->twoFactor->first() }}</x-ui.alert>@endif

                    @if ($recoveryCodes)
                        <div class="mt-5 rounded-[4px] border border-accent bg-accent/5 p-4">
                            <p class="font-medium text-ink">{{ __('profile.twoFactor.codes.title') }}</p>
                            <p class="mt-1 text-sm text-ink-2">{{ __('profile.twoFactor.codes.intro') }}</p>
                            <ul class="figures mt-3 grid grid-cols-2 gap-1 font-mono text-sm text-ink" aria-label="{{ __('profile.twoFactor.codes.title') }}">
                                @foreach ($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach
                            </ul>
                            <a download="financemaster-kurtarma-kodlari.txt" class="mt-3 inline-block text-sm text-accent underline underline-offset-2"
                                href="data:text/plain;charset=utf-8,{{ rawurlencode(__('profile.twoFactor.codes.fileHeader', ['email' => $user->email])."\n\n".implode("\n", $recoveryCodes)."\n") }}">{{ __('web.profile.codesDownload') }}</a>
                            <p class="mt-1 text-xs text-ink-3">{{ __('web.profile.codesOnce') }}</p>
                        </div>
                    @endif

                    @if ($setup)
                        <div class="mt-5 space-y-3 text-sm">
                            <p class="text-ink-2">{{ __('web.profile.setupManual') }}</p>
                            <p><span class="text-xs text-ink-3">{{ __('web.profile.setupKey') }}</span><br><code class="font-mono text-base tracking-wider text-ink select-all">{{ trim(chunk_split($setup['secret'], 4, ' ')) }}</code></p>
                            <p><a href="{{ $setup['uri'] }}" class="text-accent underline underline-offset-2">{{ __('web.profile.setupLink') }}</a></p>
                            <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="w-40"><x-ui.field name="code" id="iki-adim-kod" bag="twoFactor" :label="__('profile.twoFactor.scan.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="16" required autofocus /></div>
                                <x-ui.button type="submit">{{ __('profile.twoFactor.scan.confirm') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('profile.two-factor.cancel') }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="quiet">{{ __('profile.twoFactor.cancel') }}</x-ui.button>
                            </form>
                        </div>
                    @elseif ($twoFactorOn)
                        <p class="mt-4 text-sm text-ink-2">{{ __('profile.twoFactor.onIntro') }}</p>
                        <p class="mt-1 text-xs text-ink-3">{{ __('web.profile.codesLeft', ['count' => $sec['codesLeft'], 'total' => AccountSecurity::total()]) }}</p>
                        <form method="POST" action="{{ route('profile.two-factor.codes') }}" class="mt-4 flex flex-wrap items-end gap-2">
                            @csrf
                            <div class="w-56"><x-ui.field name="password" id="iki-adim-kod-sifre" type="password" bag="twoFactor" :label="__('profile.twoFactor.password')" autocomplete="current-password" required /></div>
                            <x-ui.button type="submit" variant="quiet">{{ __('profile.twoFactor.regenerate') }}</x-ui.button>
                        </form>
                        <details class="mt-4">
                            <summary class="cursor-pointer text-sm text-danger">{{ __('profile.twoFactor.disable') }}</summary>
                            <form method="POST" action="{{ route('profile.two-factor.disable') }}" class="mt-3 space-y-3">
                                @csrf
                                @method('DELETE')
                                <p class="text-sm text-ink-2">{{ __('profile.twoFactor.disableIntro') }}</p>
                                <x-ui.field name="password" id="iki-adim-kapat-sifre" type="password" bag="twoFactor" :label="__('profile.twoFactor.password')" autocomplete="current-password" required />
                                <x-ui.field name="code" id="iki-adim-kapat-kod" bag="twoFactor" :label="__('profile.twoFactor.disableCode')" autocomplete="one-time-code" maxlength="32" required />
                                <x-ui.button type="submit" variant="danger">{{ __('profile.twoFactor.disableConfirm') }}</x-ui.button>
                            </form>
                        </details>
                    @else
                        <p class="mt-4 text-sm text-ink-2">{{ $setupPending ? __('web.profile.setupPending') : __('profile.twoFactor.offIntro') }}</p>
                        <form method="POST" action="{{ route('profile.two-factor.begin') }}" class="mt-4 flex flex-wrap items-end gap-2">
                            @csrf
                            <div class="w-56"><x-ui.field name="password" id="iki-adim-ac-sifre" type="password" bag="twoFactor" :label="__('profile.twoFactor.password').' '.__('profile.twoFactor.passwordHint')" autocomplete="current-password" required /></div>
                            <x-ui.button type="submit">{{ __('profile.twoFactor.enable') }}</x-ui.button>
                        </form>
                        @if ($setupPending)
                            <form method="POST" action="{{ route('profile.two-factor.cancel') }}" class="mt-2">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="quiet">{{ __('profile.twoFactor.cancel') }}</x-ui.button>
                            </form>
                        @endif
                    @endif
                </section>

                {{-- Veri hakları --}}
                <section id="veriler" aria-labelledby="veriler-baslik" class="scroll-mt-20">
                    <h2 id="veriler-baslik" class="{{ $h2 }}">{{ __('dataRights.title') }}</h2>

                    <h3 class="mt-5 font-medium text-ink">{{ __('dataRights.export.title') }}</h3>
                    <p class="mt-1 text-sm text-ink-2">{{ __('dataRights.export.intro') }}</p>
                    <form method="POST" action="{{ route('profile.export') }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="w-56"><x-ui.field name="password" id="veri-sifre" type="password" bag="export" :label="__('dataRights.password')" autocomplete="current-password" required /></div>
                        <x-ui.button type="submit" variant="quiet">{{ __('dataRights.export.submit') }}</x-ui.button>
                    </form>

                    <h3 class="mt-8 font-medium text-danger">{{ __('dataRights.delete.title') }}</h3>
                    @if ($user->deletion_scheduled_at)
                        <p class="mt-1 text-sm text-ink-2">{{ __('dataRights.delete.pending', ['date' => $date($user->deletion_scheduled_at)]) }}</p>
                    @else
                        <p class="mt-1 text-sm text-ink-2">{{ __('dataRights.delete.intro') }}</p>
                        <details class="mt-3">
                            <summary class="cursor-pointer text-sm text-danger">{{ __('dataRights.delete.start') }}</summary>
                            <form method="POST" action="{{ route('profile.deletion.request') }}" class="mt-3 space-y-3">
                                @csrf
                                <ul class="list-disc space-y-1 pl-5 text-sm text-ink-2">
                                    <li>{{ __('dataRights.delete.what') }}</li>
                                    <li>{{ __('dataRights.delete.grace') }}</li>
                                    <li>{{ __('dataRights.delete.exportFirst') }}</li>
                                </ul>
                                <x-ui.field name="password" id="silme-sifre" type="password" bag="deletion" :label="__('dataRights.password')" autocomplete="current-password" required />
                                @if ($twoFactorOn)
                                    <x-ui.field name="code" id="silme-kod" bag="deletion" :label="__('dataRights.delete.code')" autocomplete="one-time-code" maxlength="32" required />
                                @endif
                                <x-ui.field name="confirm_email" id="silme-eposta" type="email" bag="deletion" :label="__('web.profile.confirmEmail').': '.$user->email" autocomplete="off" required />
                                <x-ui.button type="submit" variant="danger">{{ __('dataRights.delete.submit') }}</x-ui.button>
                            </form>
                        </details>
                    @endif
                </section>
            @endunless
        </div>

        <aside aria-labelledby="guvenlik-baslik" class="h-fit rounded-[4px] border border-rule bg-sheet p-4 text-sm">
            <h2 id="guvenlik-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('web.profile.security') }}</h2>
            <p @class(['mt-2', 'text-ink' => $sec['next'] === null, 'font-medium text-danger' => $sec['next'] === 'deletion', 'font-medium text-ink' => ! in_array($sec['next'], [null, 'deletion'], true)])>
                {{ __('web.profile.next.'.($sec['next'] ?? 'none'), ['count' => $sec['codesLeft'] ?? 0]) }}
            </p>
            <ul class="mt-3 space-y-1.5">
                @foreach ($sec['checks'] as $key => $ok)
                    {{-- İki adımlı doğrulama kapalıyken kurtarma kodu yoktur; satırı da yazılmaz. --}}
                    @continue($key === 'recoveryCodes' && $sec['codesLeft'] === null)
                    <li class="flex items-center gap-2 {{ $ok ? 'text-ink-2' : 'text-ink' }}">
                        <x-icon :name="$ok ? 'check' : 'alert-triangle'" :size="15" @class(['text-income' => $ok, 'text-danger' => ! $ok]) />
                        {{ __('web.profile.'.($ok ? 'checks' : 'issues').'.'.$key) }}
                    </li>
                @endforeach
            </ul>
        </aside>
    </div>
</x-layouts.app>

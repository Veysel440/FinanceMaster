{{-- Şifre doğrulandı; doğrulama belirteci yalnızca sunucu oturumunda durur. --}}
<x-layouts.auth :title="__('auth.twoFactor.title')">
    <form method="POST" action="{{ route('two-factor.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="mode" value="{{ $recovery ? 'recovery' : 'code' }}">
        <p class="text-sm text-ink-2">{{ $recovery ? __('auth.twoFactor.recoveryIntro') : __('auth.twoFactor.intro') }}</p>
        @if ($recovery)
            <x-ui.field name="recovery_code" :label="__('auth.twoFactor.recoveryLabel')" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="32" required autofocus class="font-mono tracking-wider" />
        @else
            <x-ui.field name="code" :label="__('auth.twoFactor.codeLabel')" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus class="font-mono text-lg tracking-[0.3em]" />
        @endif
        <x-ui.button class="w-full py-2.5">{{ __('auth.twoFactor.submit') }}</x-ui.button>
    </form>
    <div class="flex flex-wrap justify-between gap-2 pt-4 text-sm">
        <x-ui.button variant="link" :href="route('two-factor.create', $recovery ? [] : ['kurtarma' => 1])">
            {{ $recovery ? __('auth.twoFactor.useApp') : __('auth.twoFactor.useRecovery') }}
        </x-ui.button>
        <form method="POST" action="{{ route('two-factor.cancel') }}">
            @csrf
            <x-ui.button variant="link">{{ __('auth.twoFactor.back') }}</x-ui.button>
        </form>
    </div>
</x-layouts.auth>

<x-layouts.auth :title="__('auth.reset.title')">
    @if (! $token || ! $email)
        <x-ui.alert>{{ __('auth.reset.missing') }}</x-ui.alert>
        <p class="mt-4 text-sm"><a href="{{ route('password.request') }}" class="font-medium text-accent underline underline-offset-2">{{ __('auth.reset.requestNew') }}</a></p>
    @else
        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <p class="text-sm text-ink-2">{{ __('auth.reset.introFor', ['email' => $email]) }}</p>
            @error('email')
                <x-ui.alert>{{ $message }}</x-ui.alert>
            @enderror
            @error('token')
                <x-ui.alert>{{ $message }}</x-ui.alert>
            @enderror
            <x-ui.field name="password" type="password" :label="__('auth.reset.new')" :hint="__('auth.fields.passwordHint')" autocomplete="new-password" required autofocus />
            <x-ui.field name="password_confirmation" type="password" :label="__('auth.reset.confirm')" autocomplete="new-password" required />
            <p class="text-xs text-ink-3">{{ __('auth.reset.note') }}</p>
            <x-ui.button class="w-full py-2.5">{{ __('auth.reset.submit') }}</x-ui.button>
        </form>
    @endif
</x-layouts.auth>

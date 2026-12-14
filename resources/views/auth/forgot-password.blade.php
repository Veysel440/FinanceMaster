<x-layouts.auth :title="__('auth.forgot.title')">
    @if ($sentTo)
        <x-ui.alert tone="good">{{ __('auth.forgot.sent', ['email' => $sentTo]) }}</x-ui.alert>
        <p class="mt-3 text-sm text-ink-2">{{ __('auth.forgot.sentHint') }}</p>
    @else
        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf
            <p class="text-sm text-ink-2">{{ __('auth.forgot.intro') }}</p>
            <x-ui.field name="email" type="email" :label="__('auth.fields.email')" autocomplete="email" maxlength="255" required autofocus />
            <x-ui.button class="w-full py-2.5">{{ __('auth.forgot.submit') }}</x-ui.button>
        </form>
    @endif
    <p class="mt-6 text-sm"><a href="{{ route('login') }}" class="text-ink-2 underline underline-offset-2 hover:text-accent">{{ __('auth.forgot.toLogin') }}</a></p>
</x-layouts.auth>

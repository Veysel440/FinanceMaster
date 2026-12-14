<x-layouts.auth :title="__('auth.register.title')">
    @if (! $registrationEnabled)
        <x-ui.alert tone="info">{{ __('auth.register.closed') }}</x-ui.alert>
        <p class="mt-4 text-sm"><a href="{{ route('login') }}" class="font-medium text-accent underline underline-offset-2">{{ __('auth.register.closedCta') }}</a></p>
    @else
        <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
            @csrf
            <x-ui.field name="name" :label="__('auth.fields.name')" autocomplete="name" maxlength="255" required autofocus />
            <x-ui.field name="email" type="email" :label="__('auth.fields.email')" autocomplete="email" maxlength="255" required />
            <x-ui.field name="password" type="password" :label="__('auth.fields.password')" :hint="__('auth.fields.passwordHint')" autocomplete="new-password" required />
            <x-ui.field name="password_confirmation" type="password" :label="__('auth.fields.passwordConfirm')" autocomplete="new-password" required />
            <x-ui.button class="w-full py-2.5">{{ __('auth.register.submit') }}</x-ui.button>
            <p class="pt-2 text-sm text-ink-2">
                {{ \App\View\RichText::render(__('auth.register.haveAccount'), ['link' => fn ($c) => '<a href="'.e(route('login')).'" class="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">'.$c.'</a>']) }}
            </p>
        </form>
    @endif
</x-layouts.auth>

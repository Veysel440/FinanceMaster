<x-layouts.auth :title="__('auth.login.title')" :rates="$rates">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <x-ui.field name="email" type="email" :label="__('auth.fields.email')" autocomplete="email" required autofocus />
        <x-ui.field name="password" type="password" :label="__('auth.fields.password')" autocomplete="current-password" required />
        <p class="-mt-2 text-right text-sm">
            <a href="{{ route('password.request') }}" class="text-ink-2 underline underline-offset-2 hover:text-accent">{{ __('auth.login.forgot') }}</a>
        </p>
        <x-ui.button class="w-full py-2.5">{{ __('auth.login.submit') }}</x-ui.button>
        @if ($registrationEnabled)
            <p class="pt-2 text-sm text-ink-2">
                {{ \App\View\RichText::render(__('auth.login.noAccount'), ['link' => fn ($c) => '<a href="'.e(route('register')).'" class="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">'.$c.'</a>']) }}
            </p>
        @endif
    </form>

    @if ($demo['enabled'])
        <form method="POST" action="{{ route('demo.start') }}" class="mt-6 border-t border-rule pt-5">
            @csrf
            <x-ui.button variant="quiet" class="w-full py-2.5">{{ __('demo.start.button') }}</x-ui.button>
            <p class="mt-2 text-xs text-ink-3">{{ __('demo.start.hint', ['hours' => $demo['ttl_hours']]) }}</p>
        </form>
    @endif
</x-layouts.auth>

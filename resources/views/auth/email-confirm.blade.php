{{-- Yeni e-posta adresini onaylama: bağlantıyı açmak bir şey değiştirmez, onay düğmeyle verilir. --}}
<x-layouts.auth :title="__('web.emailChange.title')">
    @error('token')<x-ui.alert class="mb-4">{{ $message }}</x-ui.alert>@enderror
    @if ($token)
        <form method="POST" action="{{ route('email-change.confirm') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <p class="text-sm text-ink-2">{{ __('web.emailChange.intro') }}</p>
            <x-ui.button class="w-full py-2.5">{{ __('web.emailChange.submit') }}</x-ui.button>
        </form>
    @elseif (! $errors->has('token'))
        <x-ui.alert>{{ __('web.emailChange.invalid') }}</x-ui.alert>
    @endif
    <p class="mt-6 text-sm"><a href="{{ route('login') }}" class="text-ink-2 underline underline-offset-2 hover:text-accent">{{ __('web.emailChange.toLogin') }}</a></p>
</x-layouts.auth>

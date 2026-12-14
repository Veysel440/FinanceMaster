{{-- Oturum açmış sayfaların kabuğu: gezinme + içerik alanı. --}}
@props(['title' => null])
<x-layouts.base :title="$title">
    @include('partials.nav')
    <main id="icerik" class="px-4 pt-6 pb-28 sm:px-6 lg:ml-60 lg:px-10 lg:pt-10 lg:pb-12">
        <div class="settle mx-auto max-w-6xl">
            @if (session('status'))
                <x-ui.alert tone="good" class="mb-6">{{ session('status') }}</x-ui.alert>
            @endif
            {{ $slot }}
        </div>
    </main>
</x-layouts.base>

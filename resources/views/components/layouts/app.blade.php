{{-- Oturum açmış sayfaların kabuğu: gezinme + içerik alanı. --}}
@props(['title' => null])
<x-layouts.base :title="$title">
    @include('partials.nav')
    <main id="icerik" class="px-4 pt-6 pb-28 sm:px-6 lg:ml-60 lg:px-10 lg:pt-10 lg:pb-12">
        <div class="settle-each mx-auto max-w-6xl">
            @if (auth()->user()?->deletion_scheduled_at)
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-[4px] border border-danger bg-danger-wash p-4 text-sm" role="status">
                    <p class="text-ink"><strong>{{ __('dataRights.banner.title') }}</strong> {{ __('dataRights.banner.body', ['date' => auth()->user()->deletion_scheduled_at->locale(app()->getLocale())->translatedFormat('j F Y H:i')]) }}</p>
                    <form method="POST" action="{{ route('profile.deletion.cancel') }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="quiet">{{ __('dataRights.banner.cancel') }}</x-ui.button>
                    </form>
                </div>
            @endif
            @if (session('status'))
                <x-ui.alert tone="good" class="mb-6">{{ \App\View\PrivateText::format((string) session('status'), \App\View\Privacy::enabled()) }}</x-ui.alert>
            @endif
            {{ $slot }}
        </div>
    </main>
</x-layouts.base>

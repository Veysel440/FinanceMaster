{{--
    Bildirimler: güne göre öbekli liste. "Git" bildirimi okundu yapıp ilgili
    sayfaya götürür; "Okundu say" yalnızca işaretler. Sayfalama ?sayfa ile.
    Metinler hazır cümledir; gizlilik modunda içlerindeki tutarlar çizimde gizlenir.
--}}
@use('App\Http\Resources\Notification\NotificationResource')
@use('App\View\Privacy')
@use('App\View\PrivateText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
@endphp
<x-layouts.app :title="__('notifications.title')">
    <x-ui.page-header :title="__('notifications.title')" :note="__('notifications.note')" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink-2">{{ $unread > 0 ? trans_choice('notifications.unreadNote', $unread, ['count' => $unread]) : __('web.notifications.allCaughtUp') }}</p>
        @if ($unread > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <x-ui.button type="submit" variant="quiet">{{ __('notifications.markAllRead') }}</x-ui.button>
            </form>
        @endif
    </div>

    @if ($groups === [])
        <x-ui.sheet>
            <div class="p-6">
                <p class="font-serif text-lg text-ink">{{ __('notifications.empty.title') }}</p>
                <p class="mt-1 text-sm text-ink-2">{{ __('notifications.empty.hint') }}</p>
            </div>
        </x-ui.sheet>
    @else
        <div class="max-w-3xl space-y-8">
            @foreach ($groups as $key => $items)
                <section aria-labelledby="bildirim-{{ $key }}">
                    <h2 id="bildirim-{{ $key }}" class="mb-2 text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('web.notifications.groups.'.$key) }}</h2>
                    <ul class="divide-y divide-rule rounded-[4px] border border-rule bg-sheet">
                        @foreach ($items as $n)
                            @php
                                $title = PrivateText::format((string) ($n->data['title'] ?? ''), $masked);
                                $unreadItem = $n->read_at === null;
                                $hasLink = NotificationResource::internalPath($n->data['url'] ?? null) !== null;
                            @endphp
                            <li @class(['flex gap-3 px-4 py-3', 'bg-accent/5' => $unreadItem])>
                                <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-accent' => $unreadItem, 'bg-transparent' => ! $unreadItem]) aria-hidden="true"></span>
                                <div class="min-w-0 flex-1">
                                    <p @class(['text-sm', 'font-semibold text-ink' => $unreadItem, 'text-ink-2' => ! $unreadItem])>
                                        @if ($unreadItem)<span class="sr-only">{{ __('notifications.unreadPrefix') }}</span>@endif{{ $title }}
                                    </p>
                                    @if (! empty($n->data['body']))<p class="mt-0.5 text-sm text-ink-2">{{ PrivateText::format((string) $n->data['body'], $masked) }}</p>@endif
                                    <time datetime="{{ $n->created_at->toIso8601String() }}" class="mt-1 block text-xs text-ink-3">{{ $n->created_at->locale($locale)->translatedFormat($key === 'today' || $key === 'yesterday' ? 'H:i' : 'j F, H:i') }}</time>
                                </div>
                                <div class="flex shrink-0 items-start gap-1">
                                    @if ($hasLink)
                                        <form method="POST" action="{{ route('notifications.open', $n->id) }}">
                                            @csrf
                                            <x-ui.button type="submit" variant="quiet" aria-label="{{ __('notifications.openItem', ['title' => $title]) }}">{{ __('notifications.open') }}</x-ui.button>
                                        </form>
                                    @endif
                                    @if ($unreadItem)
                                        <form method="POST" action="{{ route('notifications.read', $n->id) }}">
                                            @csrf
                                            <x-ui.button type="submit" variant="quiet">{{ __('notifications.markRead') }}</x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            @if ($paginator->hasPages())
                <nav class="flex items-center justify-between text-sm" aria-label="{{ __('notifications.title') }}">
                    @if ($paginator->previousPageUrl())<a href="{{ $paginator->previousPageUrl() }}" class="text-accent underline underline-offset-2">← {{ __('transactions.pagination.previous') }}</a>@else<span></span>@endif
                    <span class="text-ink-3">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
                    @if ($paginator->nextPageUrl())<a href="{{ $paginator->nextPageUrl() }}" class="text-accent underline underline-offset-2">{{ __('transactions.pagination.next') }} →</a>@else<span></span>@endif
                </nav>
            @endif
        </div>
    @endif
</x-layouts.app>

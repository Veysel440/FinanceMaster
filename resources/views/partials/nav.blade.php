{{--
    Uygulama kabuğu gezinmesi.
    Geniş ekranda: cilt bezi renginde sol ray; etkin sayfa kâğıda bağlanan sekme gibi görünür.
    Mobilde: üstte ince başlık, altta sekme çubuğu ve ortada "Yeni kayıt" düğmesi.
--}}
@php
    // Bölüm => [adres, metin anahtarı, simge]. Etkin sayfanın bölümü açık gelir.
    $sections = [
        'general' => [['/', 'overview', 'book-open'], ['/financial-health', 'financialHealth', 'heart-pulse'], ['/insights', 'insights', 'lightbulb']],
        'money' => [['/transactions', 'transactions', 'receipt-text'], ['/accounts', 'accounts', 'landmark'], ['/cards', 'cards', 'credit-card'], ['/debts', 'debts', 'hand-coins'], ['/savings-circles', 'circles', 'users-round'], ['/calendar', 'calendar', 'calendar-days']],
        'planning' => [['/spending-plan', 'spendingPlan', 'calculator'], ['/budgets', 'budgets', 'wallet'], ['/goals', 'goals', 'piggy-bank'], ['/projects', 'projects', 'folder-open'], ['/emergency-fund', 'emergencyFund', 'life-buoy'], ['/cashflow', 'cashflow', 'chart-spline'], ['/scenarios', 'scenarios', 'flask-conical']],
        'regular' => [['/recurring', 'recurring', 'repeat'], ['/salary', 'salary', 'banknote'], ['/subscriptions', 'subscriptions', 'calendar-sync'], ['/rent', 'rent', 'house'], ['/rent-tax', 'rentTax', 'file-text'], ['/recurring#bekleyenler', 'pendingBills', 'file-clock']],
        'assets' => [['/net-worth', 'netWorth', 'scale'], ['/term-deposits', 'deposits', 'vault'], ['/pension', 'pension', 'umbrella'], ['/portfolio', 'portfolio', 'gem'], ...(config('stocks.enabled') ? [['/stocks', 'stocks', 'chart-candlestick']] : []), ['/rates', 'rates', 'coins'], ['/vehicles', 'vehicles', 'car'], ['/warranties', 'warranties', 'shield-check']],
        'analysis' => [['/reports', 'reports', 'chart-column'], ['/year-review', 'yearReview', 'calendar-range'], ['/inflation', 'inflation', 'trending-up']],
        'tools' => [['/import', 'import', 'file-up'], ['/sms', 'sms', 'message-square-text'], ['/categories', 'categories', 'tags'], ['/rules', 'rules', 'wand-sparkles']],
        'settings' => [['/notifications', 'notifications', 'bell'], ['/profile', 'profile', 'user-round'], ['/settings', 'settings', 'settings']],
    ];
    $path = '/'.ltrim(request()->path(), '/');
    $isCurrent = fn (string $href) => $href === '/' ? $path === '/' : ($path === $href || str_starts_with($path, $href.'/'));
    $user = auth()->user();
    // Genel bakışta para hareketleri de açıktır; ilk bölüm hep açık gelir.
    $isOpen = fn (string $section) => $section === 'general' || ($section === 'money' && $path === '/') || collect($sections[$section])->contains(fn (array $l) => $isCurrent($l[0]));
@endphp

{{-- Geniş ekran: sol ray --}}
<nav aria-label="{{ __('common.nav.mainMenu') }}" class="fixed inset-y-0 left-0 z-30 hidden w-60 flex-col overflow-y-auto [scrollbar-color:var(--color-cloth-muted)_transparent] [scrollbar-width:thin] bg-cloth pt-6 pb-4 pl-4 lg:flex">
    <div class="pr-4">
        <a href="{{ url('/') }}" class="inline-flex items-baseline gap-2 text-cloth-ink">
            <span class="font-serif text-xl font-semibold tracking-[-0.01em]">{{ __('common.brand') }}</span>
            <span class="sr-only">{{ __('common.nav.home') }}</span>
        </a>
    </div>

    <a href="{{ url('/transactions/yeni') }}" aria-keyshortcuts="N" data-shortcut="n"
        class="mt-6 mr-4 inline-flex items-center justify-center gap-2 rounded-[3px] bg-accent px-3 py-2 text-sm font-semibold text-accent-ink transition-colors hover:bg-accent-hover">
        <x-icon name="plus" :size="16" /> {{ __('common.nav.newEntry') }}
        <kbd class="ml-auto rounded-[2px] border border-accent-ink/40 px-1 text-[0.65rem] font-normal opacity-80" aria-hidden="true">N</kbd>
    </a>

    <div class="mt-5 space-y-1">
        @foreach ($sections as $section => $links)
            <details class="group" @if ($isOpen($section)) open @endif>
                <summary class="mr-4 flex cursor-pointer list-none items-center justify-between rounded-[3px] py-1.5 pr-2 pl-3 text-xs font-semibold tracking-wide text-cloth-muted uppercase hover:text-cloth-ink [&::-webkit-details-marker]:hidden">
                    {{ __('common.nav.section.'.$section) }}<x-icon name="chevron-down" :size="14" class="group-open:rotate-180" />
                </summary>
                <ul class="mb-2 space-y-0.5">
                    @foreach ($links as [$href, $key, $icon])
                        @php($current = $isCurrent($href))
                        <li>
                            <a href="{{ url($href) }}" @if ($current) aria-current="page" @endif @class([
                                'relative flex items-center gap-3 rounded-l-[4px] py-1.5 pr-4 pl-3 text-[0.95rem] transition-colors duration-150',
                                'bg-paper font-semibold text-ink' => $current,
                                'text-cloth-muted hover:bg-cloth-2 hover:text-cloth-ink' => ! $current,
                            ])>
                                <x-icon :name="$icon" @class(['text-accent' => $current]) />
                                {{ __('common.nav.'.$key) }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>

    <div class="mt-auto space-y-4 pt-6 pr-4">
        <div class="flex items-center justify-between gap-2">
            <x-theme-switch />
            <x-privacy-toggle />
        </div>
        <div class="flex items-center gap-3 border-t border-cloth-ink/15 pt-4">
            <a href="{{ url('/profile') }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-[3px] text-cloth-ink hover:text-white">
                <span class="shrink-0 rounded-full bg-cloth-2 text-cloth-ink"><x-avatar :user="$user" :size="34" /></span>
                <span class="min-w-0">
                    <span class="block truncate text-sm font-medium">{{ $user->name }}</span>
                    <span @class(['block text-xs', 'text-accent' => $isCurrent('/profile'), 'text-cloth-muted' => ! $isCurrent('/profile')])>{{ __('common.nav.profile') }}</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" title="{{ __('common.nav.logout') }}" class="rounded-[3px] p-2 text-cloth-muted transition-colors hover:bg-cloth-2 hover:text-cloth-ink">
                    <x-icon name="log-out" :size="17" />
                    <span class="sr-only">{{ __('common.nav.logout') }}</span>
                </button>
            </form>
        </div>
    </div>
</nav>

{{-- Mobil: üst başlık --}}
<header class="sticky top-0 z-30 flex items-center justify-between bg-cloth px-4 py-2.5 lg:hidden">
    <a href="{{ url('/') }}" class="font-serif text-xl font-semibold tracking-[-0.01em] text-cloth-ink">{{ __('common.brand') }}</a>
    <span class="flex items-center gap-2">
        <x-privacy-toggle />
        <a href="{{ url('/profile') }}" aria-label="{{ __('common.nav.profile') }}" class="rounded-full bg-cloth-2 text-cloth-ink"><x-avatar :user="$user" :size="32" /></a>
    </span>
</header>

{{-- Mobil: alt sekme çubuğu ve tüm bölümler (Alpine: mobileMenu) --}}
<div x-data="mobileMenu" class="lg:hidden">
    <nav aria-label="{{ __('common.nav.bottomMenu') }}" class="fixed inset-x-0 bottom-0 z-40 border-t border-rule-strong bg-sheet/95 pb-[env(safe-area-inset-bottom)] backdrop-blur">
        <ul class="grid grid-cols-5 items-end">
            @foreach ([['/', 'overviewShort', 'book-open'], ['/transactions', 'transactions', 'receipt-text']] as [$href, $key, $icon])
                <li>
                    <a href="{{ url($href) }}" @if ($isCurrent($href)) aria-current="page" @endif @class(['flex flex-col items-center gap-0.5 py-2 text-[0.7rem]', 'font-semibold text-ink' => $isCurrent($href), 'text-ink-3' => ! $isCurrent($href)])>
                        <x-icon :name="$icon" :size="20" @class(['text-accent' => $isCurrent($href)]) />
                        {{ __('common.nav.'.$key) }}
                    </a>
                </li>
            @endforeach
            <li class="flex justify-center">
                <a href="{{ url('/transactions/yeni') }}" class="-mt-5 mb-1.5 flex h-14 w-14 flex-col items-center justify-center rounded-full bg-accent text-accent-ink shadow-[0_6px_16px_-6px_rgb(0_0_0/0.45)] ring-4 ring-paper">
                    <x-icon name="plus" :size="24" />
                    <span class="sr-only">{{ __('common.nav.newEntry') }}</span>
                </a>
            </li>
            <li>
                <a href="{{ url('/budgets') }}" @if ($isCurrent('/budgets')) aria-current="page" @endif @class(['flex flex-col items-center gap-0.5 py-2 text-[0.7rem]', 'font-semibold text-ink' => $isCurrent('/budgets'), 'text-ink-3' => ! $isCurrent('/budgets')])>
                    <x-icon name="wallet" :size="20" @class(['text-accent' => $isCurrent('/budgets')]) />
                    {{ __('common.nav.budgets') }}
                </a>
            </li>
            <li>
                <button type="button" x-ref="openButton" x-on:click="open" x-bind:aria-expanded="isOpen" aria-controls="mobil-menu" class="flex w-full flex-col items-center gap-0.5 py-2 text-[0.7rem] text-ink-3">
                    <x-icon name="menu" :size="20" />
                    {{ __('common.nav.menu') }}
                </button>
            </li>
        </ul>
    </nav>

    <div x-show="isOpen" x-cloak x-on:keydown.escape.window="close" class="fixed inset-0 z-50">
        <button type="button" aria-label="{{ __('common.nav.closeMenu') }}" tabindex="-1" class="absolute inset-0 bg-ink/40" x-on:click="close"></button>
        <div id="mobil-menu" x-ref="dialog" x-on:keydown.tab="trap" role="dialog" aria-modal="true" aria-label="{{ __('common.nav.menu') }}" class="settle absolute inset-x-0 bottom-0 max-h-[90dvh] overflow-y-auto overscroll-contain rounded-t-[10px] bg-cloth px-4 pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))] text-cloth-ink">
            <div class="mb-3 flex items-center justify-between">
                <span class="font-serif text-lg font-semibold">{{ __('common.nav.sections') }}</span>
                <button type="button" x-on:click="close" x-ref="closeButton" class="rounded-[3px] p-2 text-cloth-muted hover:text-cloth-ink">
                    <x-icon name="x" :size="20" />
                    <span class="sr-only">{{ __('common.nav.close') }}</span>
                </button>
            </div>
            <div class="space-y-1">
                @foreach ($sections as $section => $links)
                    <details class="group" @if ($isOpen($section)) open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between rounded-[4px] px-3 py-2.5 text-sm font-semibold text-cloth-ink hover:bg-cloth-2 [&::-webkit-details-marker]:hidden">
                            {{ __('common.nav.section.'.$section) }}<x-icon name="chevron-down" :size="16" class="text-cloth-muted group-open:rotate-180" />
                        </summary>
                        <ul class="grid grid-cols-2 gap-1 pb-2">
                            @foreach ($links as [$href, $key, $icon])
                                <li>
                                    <a href="{{ url($href) }}" @if (str_contains($href, '#')) x-on:click="close" @endif @if ($isCurrent($href)) aria-current="page" @endif @class(['flex items-center gap-3 rounded-[4px] px-3 py-3', 'bg-paper font-semibold text-ink' => $isCurrent($href), 'hover:bg-cloth-2' => ! $isCurrent($href)])>
                                        <x-icon :name="$icon" @class(['text-accent' => $isCurrent($href), 'text-cloth-muted' => ! $isCurrent($href)]) />
                                        {{ __('common.nav.'.$key) }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-cloth-ink/15 pt-4">
                <x-theme-switch />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 rounded-[3px] px-3 py-2 text-sm text-cloth-muted hover:text-cloth-ink">
                        <x-icon name="log-out" :size="16" /> {{ __('common.nav.logout') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

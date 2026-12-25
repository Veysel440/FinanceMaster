{{--
    Genel bakış. Bütün rakamlar sunucuda tam sayı kuruşla hesaplanır; grafikler
    sunucuda çizilen SVG ve CSS'tir, JavaScript grafik kütüphanesi yoktur.
    Gizlilik modunda tutarlar sayfaya hiç yazılmaz.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\PercentText')
@use('App\View\Privacy')
@use('App\View\RichText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $cur = $o['currency'];
    $money = fn (int $minor, ?string $code = null) => MoneyFormatter::format($minor, $code ?? $cur, $locale, $masked);
    $until = $o['month']->locale($locale)->translatedFormat('j').($o['today']->day > 1 ? '–'.$o['today']->day : '').' '.$o['today']->locale($locale)->translatedFormat('F');
    $top = $o['categories'][0] ?? null;
    $exceeded = array_column(array_filter($o['budgets'], fn ($b) => $b['exceeded']), 'name');
    $dayOfMonth = $o['today']->day;
    // Bütçe dönemi maaş gününden başlıyorsa kesik çizgi o dönemi gösterir (ADR 0039).
    $bp = $o['budgetPeriod'];
    $monthProgress = $bp === null
        ? intdiv($dayOfMonth * 100, $o['today']->daysInMonth)
        : intdiv(((int) $bp->start->diffInDays($o['today']) + 1) * 100, (int) $bp->start->diffInDays($bp->end) + 1);
    $levels = ['bg-paper-2', 'bg-accent/20', 'bg-accent/45', 'bg-accent/70', 'bg-accent'];
    $trendMax = max(1, ...array_map(fn ($m) => max($m['income'], $m['expense']), $o['trend']));
    $weekdays = collect(range(1, 7))->map(fn ($d) => \Carbon\CarbonImmutable::create(2024, 1, $d)->locale($locale)->translatedFormat('D'));
@endphp
<x-layouts.app :title="__('common.nav.overview')">
    <header class="flex flex-wrap items-end justify-between gap-4 border-b border-ink pb-3">
        <h1 class="font-serif text-[2.25rem] leading-none font-semibold tracking-[-0.015em] text-ink sm:text-[3rem]">{{ $o['month']->locale($locale)->translatedFormat('F Y') }}</h1>
        <x-ui.button :href="route('transactions.create')" class="hidden sm:inline-flex"><x-icon name="plus" :size="16" />{{ __('dashboard.newEntry') }}</x-ui.button>
    </header>

    @unless ($o['hasAny'])
        <aside class="mt-8 flex flex-wrap items-center gap-4 rounded-[4px] border border-accent/50 bg-accent-wash px-5 py-4">
            <div class="min-w-0 flex-1">
                <p class="font-serif text-lg font-semibold text-ink">{{ __('onboarding.banner.title') }}</p>
                <p class="text-sm text-ink-2">{{ __('onboarding.banner.body') }}</p>
            </div>
            <x-ui.button :href="route('welcome')">{{ __('onboarding.banner.action') }}<x-icon name="arrow-right" :size="15" /></x-ui.button>
        </aside>
    @endunless

    @if ($today)
        @include('partials.today')
    @endif

    {{-- Ayın hikâyesi: çift çizgili net ve tek cümle --}}
    <section aria-label="{{ __('dashboard.summary.ariaLabel') }}" class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:gap-12">
        <div>
            <p class="text-sm text-ink-2">{{ $firstName !== '' ? __('dashboard.summary.monthNetNamed', ['name' => $firstName, 'range' => $until]) : __('dashboard.summary.monthNet', ['range' => $until]) }}</p>
            <p @class(['figures mt-1 inline-block font-serif text-[3.25rem] leading-[1.05] font-semibold tracking-[-0.02em] sm:text-[4.5rem]', 'text-danger' => $o['net'] < 0, 'text-ink' => $o['net'] >= 0])>
                <span class="double-rule inline-block pb-1">@if ($o['net'] < 0)<span aria-hidden="true">−</span><span class="sr-only">{{ __('web.dashboard.minus') }} </span>@endif{{ $money(abs($o['net'])) }}</span>
            </p>
            <p class="mt-5 max-w-[56ch] text-[1.05rem] leading-relaxed text-ink-2">
                @if ($o['income'] === 0 && $o['expense'] === 0)
                    {{ __('dashboard.story.empty') }}
                @else
                    {{ RichText::render($top
                        ? __('dashboard.story.flowWithTop', ['day' => $dayOfMonth, 'income' => $money($o['income']), 'expense' => $money($o['expense']), 'category' => $top['name']])
                        : __('dashboard.story.flow', ['day' => $dayOfMonth, 'income' => $money($o['income']), 'expense' => $money($o['expense'])]), ['b' => fn ($inner) => '<strong class="font-semibold text-ink">'.$inner.'</strong>']) }}
                    @if ($o['savingRate'] !== null && $o['savingRate'] > 0 && ! $masked)
                        {{ __('dashboard.story.savingRate', ['rate' => $o['savingRate'], 'ratePossessive' => PercentText::possessive($o['savingRate'])]) }}
                    @endif
                    @if ($exceeded !== [])
                        <span class="font-semibold text-danger">{{ __('dashboard.story.exceeded', ['categories' => implode(', ', $exceeded)]) }}</span>
                    @endif
                @endif
            </p>
            @if ($waiting > 0)
                <p class="mt-3 text-sm"><a href="{{ route('recurring.index') }}#bekleyenler" class="font-medium text-accent underline underline-offset-2">{{ trans_choice('web.recurring.waiting', $waiting, ['count' => $waiting]) }}</a></p>
            @endif
            @foreach ($o['upcoming'] as $code => $sum)
                <p class="mt-2 text-sm text-ink-3">{{ __('web.dashboard.upcoming', ['income' => $money($sum['income'], $code), 'expense' => $money($sum['expense'], $code)]) }}</p>
            @endforeach
        </div>

        <div class="self-end">
        <dl class="text-[0.95rem]">
            <div class="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                <dt class="text-ink-2">{{ __('dashboard.summary.income') }}</dt>
                <dd><x-ui.amount :minor="$o['income']" :currency="$cur" kind="income" /></dd>
            </div>
            <div class="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                <dt class="text-ink-2">{{ __('dashboard.summary.expense') }}</dt>
                <dd><x-ui.amount :minor="$o['expense']" :currency="$cur" kind="expense" /></dd>
            </div>
            @foreach ($o['others'] as $code => $other)
                <div class="flex items-baseline justify-between gap-6 border-b border-rule py-2 text-xs text-ink-3">
                    <dt>{{ __('web.dashboard.otherCurrency', ['currency' => $code]) }}</dt>
                    <dd class="flex gap-3">
                        <x-ui.amount :minor="$other['income']" :currency="$code" kind="income" />
                        <x-ui.amount :minor="$other['expense']" :currency="$code" kind="expense" />
                    </dd>
                </div>
            @endforeach
            {{-- Eldeki para: ayın farkından ayrı, birimler toplanmadan --}}
            @foreach ($cash as $f)
                <div class="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                    <dt class="font-semibold text-ink">{{ __('web.dashboard.balance') }}@if (count($cash) > 1) ({{ $f['currency'] }})@endif</dt>
                    <dd @class(['figures font-semibold whitespace-nowrap', 'text-danger' => $f['start_minor'] < 0, 'text-ink' => $f['start_minor'] >= 0])>{{ $money($f['start_minor'], $f['currency']) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                    <dt class="text-ink-2"><a href="{{ route('cashflow.index', ['birim' => $f['currency']]) }}" class="underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('web.dashboard.expected', ['days' => \App\Http\Controllers\Web\DashboardController::DAYS]) }}</a></dt>
                    <dd @class(['figures whitespace-nowrap', 'text-danger' => $f['end_minor']['expected'] < 0, 'text-ink' => $f['end_minor']['expected'] >= 0])>{{ $money($f['end_minor']['expected'], $f['currency']) }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($cash !== [])
            <p class="pt-2 text-xs text-ink-3">{{ __('web.dashboard.balanceNote') }}</p>
        @endif
        </div>
    </section>

    {{-- Altın, dolar ve euronun son durumu; fiyat yoksa hiç görünmez --}}
    @if ($rates !== [])
        <x-ui.sheet :title="__('rates.dashboardTitle')" id="kurlar" class="mt-10">
            <x-slot:aside><a href="{{ route('rates.index') }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{{ __('rates.title') }}<x-icon name="arrow-right" :size="14" /></a></x-slot:aside>
            <x-rates.live :rates="$rates" variant="strip" />
        </x-ui.sheet>
    @endif

    <div @class(['grid grid-cols-1 gap-6 lg:grid-cols-2', 'mt-6' => $rates !== [], 'mt-10' => $rates === []])>
        {{-- Günlük harcama ısı haritası --}}
        <x-ui.sheet :title="__('dashboard.daily.title')" id="gunluk">
            <x-slot:aside><span class="text-xs text-ink-3">{{ $o['month']->locale($locale)->translatedFormat('F') }}</span></x-slot:aside>
            <div class="p-4">
                <div class="grid grid-cols-7 gap-1.5 text-center" role="table" aria-label="{{ __('dashboard.daily.title') }}">
                    <div class="contents" role="row">
                        @foreach ($weekdays as $name)
                            <span role="columnheader" class="pb-1 text-[0.7rem] text-ink-3">{{ $name }}</span>
                        @endforeach
                    </div>
                    @foreach (array_chunk($o['days'], 7) as $week)
                        <div class="contents" role="row">
                            @foreach ($week as $cell)
                                @if ($cell === null)
                                    <span role="cell" aria-hidden="true"></span>
                                @else
                                    @php
                                        // Gizlilikte ton da tutarı ele verir; yalnızca harcama olan gün belli olur.
                                        $level = $masked ? min(1, $cell['level']) : $cell['level'];
                                        $label = $cell['date']->locale($locale)->translatedFormat('j F').': '.($cell['minor'] > 0 ? $money($cell['minor']) : __('web.dashboard.noSpend'));
                                    @endphp
                                    <span role="cell" title="{{ $label }}" aria-label="{{ $label }}"
                                        @class(['flex aspect-square items-center justify-center rounded-[3px] text-[0.7rem]', $levels[$level],
                                            'text-accent-ink' => $level >= 3, 'text-ink-3' => $level < 3,
                                            'opacity-40' => $cell['future'], 'ring-2 ring-ink' => $cell['date']->equalTo($o['today'])])
                                        @if ($cell['date']->equalTo($o['today'])) aria-current="date" @endif>{{ $cell['date']->day }}</span>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 flex items-center gap-1.5 text-xs text-ink-3" aria-hidden="true">
                    {{ __('web.dashboard.less') }}
                    @foreach ($levels as $class)<span class="size-3 rounded-[2px] {{ $class }}"></span>@endforeach
                    {{ __('web.dashboard.more') }}
                </p>
            </div>
        </x-ui.sheet>

        {{-- Bütçeler: dolu çubuk harcama, kesik çizgi ayın geçen kısmı --}}
        <x-ui.sheet :title="__('dashboard.budgets.title')" id="butceler">
            <x-slot:aside>@if ($bp !== null)<span class="figures mr-auto text-xs text-ink-3">{{ $bp->start->locale($locale)->translatedFormat('j M') }} – {{ $bp->end->locale($locale)->translatedFormat('j M') }}</span>@endif<a href="{{ url('/budgets') }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{{ __('dashboard.budgets.all') }}<x-icon name="arrow-right" :size="14" /></a></x-slot:aside>
            @if ($o['budgets'] === [])
                <p class="p-4 text-sm text-ink-2">{{ RichText::render(__('dashboard.budgets.empty'), ['link' => fn ($inner) => '<a href="'.e(url('/budgets')).'" class="font-medium text-ink underline">'.$inner.'</a>']) }}</p>
            @else
                <ul class="space-y-4 p-4">
                    @foreach ($o['budgets'] as $budget)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="truncate text-ink">{{ $budget['name'] }}</span>
                                <span class="figures text-ink-2">{{ $money($budget['spent'], $budget['currency']) }} / {{ $money($budget['limit'], $budget['currency']) }}</span>
                            </div>
                            <div class="relative mt-1.5 h-2 rounded-full bg-paper-2" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min($budget['percent'], 100) }}"
                                aria-label="{{ __('dashboard.budgets.usageLabel', ['category' => $budget['name']]) }}" aria-valuetext="{{ MoneyFormatter::percent($budget['percent'], $locale) }}">
                                <span @class(['absolute inset-y-0 left-0 rounded-full', 'bg-danger' => $budget['exceeded'], 'bg-ink' => ! $budget['exceeded']]) style="width: {{ min($budget['percent'], 100) }}%"></span>
                                <span class="absolute -inset-y-1 border-l-2 border-dashed border-accent" style="left: {{ $monthProgress }}%" aria-hidden="true"></span>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="border-t border-rule px-4 py-2 text-xs text-ink-3">{{ __('dashboard.budgets.legend') }}</p>
            @endif
        </x-ui.sheet>

        {{-- Son kayıtlar --}}
        <x-ui.sheet :title="__('dashboard.recent.title')" id="son-kayitlar">
            <x-slot:aside><a href="{{ route('transactions.index') }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{{ __('dashboard.recent.ledger') }}<x-icon name="arrow-right" :size="14" /></a></x-slot:aside>
            @if ($o['recent']->isEmpty())
                <p class="p-4 text-sm text-ink-2">{{ __('dashboard.recent.empty') }}</p>
            @else
                <ul class="divide-y divide-rule">
                    @foreach ($o['recent'] as $tx)
                        <li class="flex items-baseline gap-3 px-4 py-2.5">
                            <time datetime="{{ $tx->date->toDateString() }}" class="figures w-14 shrink-0 text-xs text-ink-3">{{ $tx->date->locale($locale)->translatedFormat('j M') }}</time>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm text-ink">{{ $tx->description ?: $tx->category?->name }}</span>
                                <span class="block truncate text-xs text-ink-3">{{ $tx->category?->name }}@if ($tx->splits_count) {{ trans_choice('transactions.split.more', $tx->splits_count) }}@endif</span>
                            </span>
                            <x-ui.amount :minor="$tx->amount->minor" :currency="$tx->amount->currency->value" :kind="$tx->type" class="text-sm" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.sheet>

        {{-- Nereye gitti: kategori payları --}}
        <x-ui.sheet :title="__('dashboard.whereItWent.title')" id="nereye">
            <x-slot:aside><span class="figures text-xs text-ink-3">{{ $until }}</span></x-slot:aside>
            @if ($o['categories'] === [])
                <p class="p-4 text-sm text-ink-2">{{ __('web.dashboard.noExpense') }}</p>
            @else
                <ul class="space-y-3 p-4">
                    @foreach ($o['categories'] as $category)
                        <li>
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="truncate text-ink">{{ $category['name'] }}</span>
                                <span class="figures text-ink-2">{{ $money($category['minor']) }} <span class="text-ink-3">· {{ MoneyFormatter::percent($category['share'], $locale) }}</span></span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-paper-2" aria-hidden="true"><span class="block h-full rounded-full bg-accent" style="width: {{ max($category['share'], 1) }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.sheet>
    </div>

    {{-- Son 12 ay: gelir ve gider çubukları, sunucuda çizilen SVG --}}
    <x-ui.sheet :title="__('dashboard.trend.title')" id="trend" class="mt-6">
        <div class="p-4">
            <svg viewBox="0 0 {{ count($o['trend']) * 40 }} 130" class="h-auto max-h-56 w-full" role="img" aria-labelledby="trend-baslik trend-ozet">
                <desc id="trend-ozet">{{ __('web.dashboard.trendSummary') }}</desc>
                @foreach ($o['trend'] as $i => $m)
                    @php
                        $hIn = $masked ? 0 : intdiv($m['income'] * 100, $trendMax);
                        $hOut = $masked ? 0 : max(0, intdiv($m['expense'] * 100, $trendMax));
                        $x = $i * 40 + 8;
                    @endphp
                    <g>
                        <title>{{ $m['month']->locale($locale)->translatedFormat('F Y') }}: {{ __('dashboard.summary.income') }} {{ $money($m['income']) }}, {{ __('dashboard.summary.expense') }} {{ $money($m['expense']) }}</title>
                        <rect x="{{ $x }}" y="{{ 105 - $hIn }}" width="11" height="{{ $hIn }}" class="fill-income" rx="1.5" />
                        <rect x="{{ $x + 13 }}" y="{{ 105 - $hOut }}" width="11" height="{{ $hOut }}" class="fill-ink" rx="1.5" />
                        <text x="{{ $x + 12 }}" y="122" text-anchor="middle" class="fill-ink-3 text-[9px]">{{ $m['month']->locale($locale)->translatedFormat('M') }}</text>
                    </g>
                @endforeach
                <line x1="0" y1="105.5" x2="{{ count($o['trend']) * 40 }}" y2="105.5" class="stroke-rule" />
            </svg>
            <p class="mt-2 flex gap-4 text-xs text-ink-3">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-income"></span>{{ __('dashboard.summary.income') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-ink"></span>{{ __('dashboard.summary.expense') }}</span>
            </p>
        </div>
    </x-ui.sheet>
</x-layouts.app>

{{--
    Bir hissenin sayfası (ADR 0078): eldeki, maliyet, değer, kâr, kayıtlar ve formlar.
    Fiyat kullanıcının yazdığıdır, hep günüyle görünür. Formlar "islem" sorgusuyla
    seçilir; JavaScript gerekmez. Gizlilik modunda adet, fiyat ve tutarlar gizlenir.
--}}
@use('App\Domain\Money\IntegerMath')
@use('App\Domain\Portfolio\Trade')
@use('App\Domain\Stocks\StockBook')
@use('App\Services\Stocks\StockPortfolio')
@use('App\View\AssetText')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\PortfolioView')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $price = fn (int $p) => $masked ? $money(0) : MarketRateText::price($p, $locale);
    $lots = fn (int $q) => AssetText::lots($q, $locale, $masked);
    $date = fn ($d, string $fmt = 'j M Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $tone = fn (int $m) => $m < 0 ? 'text-danger' : ($m > 0 ? 'text-income' : 'text-ink-2');
    $held = $asset?->quantity() ?? 0;
    $percent = fn (int $ratio) => ($locale === 'tr' ? '%' : '').str_replace('.', $locale === 'tr' ? ',' : '.', preg_replace('/\.?0+$/', '', \App\Domain\Market\DecimalText::fromScaled($ratio, 5))).($locale === 'tr' ? '' : '%');
@endphp
<x-layouts.app :title="$stock->code">
    <p class="mb-2 flex gap-4 text-sm">
        <a href="{{ route('portfolio.index') }}#hisseler" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('portfolio.title') }}</a>
        @if (config('stocks.enabled'))
            <a href="{{ route('stocks.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.title') }}</a>
        @endif
    </p>
    <x-ui.page-header :title="$stock->code" :note="$stock->name ?? __('stocks.list.nameless')">
        <x-slot:action>
            <a href="{{ $stock->priceUrl($locale) }}" target="_blank" rel="noopener noreferrer" class="text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.show.openPrice') }}<span class="sr-only"> {{ __('stocks.list.priceSr', ['code' => $stock->code]) }}</span></a>
        </x-slot:action>
    </x-ui.page-header>

    @if ($errors->any())
        <x-ui.alert tone="danger" :class="$errors->has('form') ? 'mb-6' : 'mb-6 lg:hidden'">{{ $errors->first() }}</x-ui.alert>
    @endif
    @if (config('stocks.enabled'))
        <p class="mb-6 text-sm lg:hidden"><a href="#ekle" class="font-medium text-accent underline underline-offset-2">{{ __('stocks.show.toForm') }}</a></p>
    @endif

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($asset === null)
                <section class="rounded-[4px] border border-rule bg-sheet p-6">
                    <h2 class="font-serif text-lg font-semibold text-ink">{{ __('stocks.show.emptyTitle') }}</h2>
                    <p class="mt-2 max-w-prose text-sm text-ink-2">{{ __('stocks.show.emptyText') }}</p>
                </section>
            @else
                <section aria-labelledby="deger-baslik">
                    <h2 id="deger-baslik" class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('stocks.show.value') }}</h2>
                    <p class="figures mt-1 font-serif text-4xl font-semibold tracking-[-0.01em] break-words text-ink sm:text-5xl">{{ $money($asset->value()) }}</p>
                    @if ($held > 0)
                        <p class="figures mt-1 text-sm text-ink-2">
                            {{ __('stocks.show.valueNote', ['lots' => $lots($held), 'price' => $price($asset->price['price']), 'date' => $date($asset->price['day'], 'j F Y')]) }}
                            @if (StockPortfolio::isOld($asset->price['day'], $today))
                                <x-ui.tag tone="accent" class="ml-1">{{ __('stocks.show.old') }}</x-ui.tag>
                            @endif
                        </p>
                    @endif
                    @if ($asset->rights !== null)
                        <div class="mt-3 max-w-prose border-l-2 {{ $asset->rights['open'] ? 'border-accent' : 'border-rule-strong' }} pl-3 text-sm text-ink-2">
                            <p class="figures">{{ __('stocks.rights.'.($asset->rights['open'] ? 'open' : 'expired'), [
                                'lots' => $lots($asset->rights['left']), 'value' => $money($asset->rights['value']),
                                'price' => $price($asset->rights['price']), 'date' => $date($asset->rights['until'], 'j F Y'),
                            ]) }}</p>
                            @if (config('stocks.enabled'))
                                <p class="mt-1 flex flex-wrap gap-x-4">
                                    @foreach (['hak-kullan', 'hak-sat'] as $f)
                                        <a href="{{ route('stocks.show', ['stock' => $stock->id, 'islem' => $f]) }}#ekle" class="font-medium text-accent underline underline-offset-2">{{ __('stocks.show.tabs.'.$f) }}</a>
                                    @endforeach
                                </p>
                            @endif
                        </div>
                    @endif
                    @if ($held > 0 && $dividends->isNotEmpty() && $asset->price['day'] < $dividends->first()->date->toDateString())
                        <p class="mt-3 max-w-prose border-l-2 border-accent pl-3 text-sm text-ink-2">{{ __('stocks.dividend.oldPrice') }}@if (config('stocks.enabled')) <a href="{{ route('stocks.show', ['stock' => $stock->id, 'islem' => 'fiyat']) }}#ekle" class="font-medium text-accent underline underline-offset-2">{{ __('stocks.show.tabs.fiyat') }}</a>@endif</p>
                    @endif
                    @php
                        $received = (int) $dividends->sum(fn ($d) => $d->amount->minor);
                        // Tek kalemden oluşan getiri ayrıca yazılmaz: o satır zaten yukarıdadır.
                        $parts = array_filter([$held > 0 ? $asset->value() - $asset->cost() : 0, $asset->gain(), $received]);
                        $return = array_sum($parts);
                    @endphp
                    <dl class="figures mt-4 grid grid-cols-1 gap-x-8 gap-y-2 border-t border-rule pt-3 sm:max-w-lg">
                        @if ($held > 0)
                            @php
                                $gain = $asset->value() - $asset->cost();
                                $points = PortfolioView::ratio($gain, $asset->cost());
                            @endphp
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('stocks.show.average') }}</dt>
                                <dd class="font-semibold text-ink">{{ $price(IntegerMath::mulDiv($asset->cost(), Trade::UNIT * 100, $held)) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('portfolio.result.cost') }}</dt>
                                <dd class="font-semibold text-ink">{{ $money($asset->cost()) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('portfolio.result.'.($gain < 0 ? 'loss' : 'gain')) }}</dt>
                                <dd class="text-right font-semibold {{ $tone($gain) }}">{{ $money(abs($gain)) }}@if ($points !== null) <span class="ml-1 text-sm font-normal">{{ AssetText::percent($points, $locale) }}</span>@endif</dd>
                            </div>
                        @endif
                        @if ($asset->gain() !== 0 || $held === 0)
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('portfolio.result.'.($asset->gain() < 0 ? 'realisedLoss' : 'realised')) }}</dt>
                                <dd class="font-semibold {{ $tone($asset->gain()) }}">{{ $money(abs($asset->gain())) }}</dd>
                            </div>
                        @endif
                        @if ($received > 0)
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-sm text-ink-2">{{ __('stocks.dividend.category') }}</dt>
                                <dd class="font-semibold text-income">{{ $money($received) }}</dd>
                            </div>
                        @endif
                        @if (count($parts) > 1)
                            <div class="flex items-baseline justify-between gap-3 border-t border-rule pt-2">
                                <dt class="text-sm font-medium text-ink">{{ __('stocks.dividend.'.($return < 0 ? 'returnLoss' : 'return')) }}</dt>
                                <dd class="font-semibold {{ $tone($return) }}">{{ $money(abs($return)) }}</dd>
                            </div>
                        @endif
                    </dl>
                    <p class="mt-3 max-w-prose text-xs text-ink-3">@if (count($parts) > 1){{ __('stocks.dividend.returnNote') }} @endif{{ __('stocks.show.method') }}</p>
                </section>

                @if ($levels !== null)
                    @include('stocks.partials.levels')
                @endif

                <x-ui.sheet :title="__('stocks.records.title')" id="kayitlar" class="scroll-mt-20">
                    <ul class="divide-y divide-rule">
                        @foreach ($trades as $t)
                            @php
                                $gain = $gains[$t->id] ?? null;
                                $details = array_filter([
                                    $lots($t->quantity).($t->price === null ? '' : ' × '.$price($t->price)),
                                    $t->fee_minor > 0 ? __('portfolio.records.fee', ['amount' => $money($t->fee_minor)]) : null,
                                    $t->transfer_id !== null ? __('portfolio.records.linked') : null,
                                    $t->note,
                                ]);
                            @endphp
                            <li class="flex items-start gap-3 px-4 py-2.5">
                                <div class="min-w-0 flex-1 sm:flex sm:gap-3">
                                    <time datetime="{{ $t->traded_on->toDateString() }}" class="figures block w-20 shrink-0 pt-0.5 text-xs text-ink-3">{{ $date($t->traded_on) }}</time>
                                    <div class="min-w-0">
                                        <p class="text-sm text-ink">{{ __('stocks.records.'.$t->side, ['asset' => $stock->code]) }}</p>
                                        <p class="figures text-xs break-words text-ink-3">{{ implode(' · ', $details) }}</p>
                                    </div>
                                </div>
                                <p class="figures shrink-0 text-right text-sm text-ink">
                                    {{ $money($t->cost_minor ?? abs($t->cash())) }}
                                    @if ($gain !== null)
                                        <span class="block text-xs {{ $tone($gain) }}">{{ __('portfolio.records.'.($gain < 0 ? 'loss' : 'gain'), ['amount' => $money(abs($gain))]) }}</span>
                                    @endif
                                </p>
                                @if (config('stocks.enabled'))
                                    <a href="{{ route('stocks.trades.edit', $t->id) }}" class="-mr-1.5 rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('portfolio.records.edit', ['date' => $date($t->traded_on)]) }}</span>
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($trades->hasPages())
                        <nav aria-label="{{ __('transactions.pagination.label') }}" class="flex items-center justify-between border-t border-rule px-4 py-2.5 text-sm">
                            @if ($trades->previousPageUrl())<a href="{{ $trades->previousPageUrl() }}#kayitlar" rel="prev" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.previous') }}</a>@else <span></span> @endif
                            <span class="figures text-ink-3">{{ __('transactions.pagination.pageOf', ['current' => $trades->currentPage(), 'last' => $trades->lastPage()]) }}</span>
                            @if ($trades->nextPageUrl())<a href="{{ $trades->nextPageUrl() }}#kayitlar" rel="next" class="text-ink-2 hover:text-ink">{{ __('transactions.pagination.next') }}</a>@else <span></span> @endif
                        </nav>
                    @endif
                </x-ui.sheet>
            @endif

            @if ($dividends->isNotEmpty())
                @include('stocks.partials.dividends')
            @endif

            @if ($events->isNotEmpty())
                <x-ui.sheet :title="__('stocks.split.title')" id="bolunmeler">
                    <ul class="divide-y divide-rule">
                        @foreach ($events as $e)
                            <li class="flex items-start gap-3 px-4 py-2.5 text-sm">
                                <time datetime="{{ $e->split_on->toDateString() }}" class="figures w-20 shrink-0 pt-0.5 text-xs text-ink-3">{{ $date($e->split_on) }}</time>
                                <p class="figures min-w-0 flex-1 text-ink">{{ implode(', ', array_filter([
                                    $e->merge_ratio === null ? null : __('stocks.split.cutOf', ['percent' => $percent(StockBook::RATIO - $e->merge_ratio)]),
                                    $e->bonus_ratio === null ? null : __('stocks.split.bonusOf', ['percent' => $percent($e->bonus_ratio)]),
                                    $e->rights_ratio === null ? null : __('stocks.split.rightsOf', ['percent' => $percent($e->rights_ratio), 'price' => $price((int) $e->rights_price), 'date' => $date($e->rights_until)]),
                                ])) }}</p>
                                @if (config('stocks.enabled'))
                                    <a href="{{ route('stocks.events.edit', $e->id) }}" class="-mr-1.5 rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('portfolio.records.edit', ['date' => $date($e->split_on)]) }}</span>
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif
        </div>

        @if (config('stocks.enabled'))
            <aside id="ekle" class="scroll-mt-20 space-y-4">
                <nav aria-label="{{ __('stocks.show.forms') }}" class="flex flex-wrap gap-1 border-b border-rule pb-2">
                    @foreach ($forms as $f)
                        <a href="{{ route('stocks.show', ['stock' => $stock->id, 'islem' => $f]) }}#ekle" @if ($f === $form) aria-current="true" @endif
                            @class(['rounded-[3px] px-2.5 py-1 text-sm', 'bg-ink text-paper' => $f === $form, 'text-ink-2 hover:text-ink' => $f !== $form])>{{ __('stocks.show.tabs.'.$f) }}</a>
                    @endforeach
                </nav>

                @if ($form === 'bolunme')
                    <form method="POST" action="{{ route('stocks.events.store', $stock->id) }}" class="space-y-4">
                        @csrf
                        <p class="text-sm text-ink-2">{{ __('stocks.split.text') }}</p>
                        @include('stocks.partials.split-fields')
                        <x-ui.button>{{ __(session('preview') ? 'portfolio.form.save' : 'stocks.split.show') }}</x-ui.button>
                    </form>
                @elseif ($form === 'temettu')
                    @include('stocks.partials.dividend-fields')
                @elseif ($form === 'seviye')
                    @include('stocks.partials.level-fields')
                @elseif ($form === 'fiyat')
                    <form method="POST" action="{{ route('stocks.prices.update') }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="single" value="1">
                        <p class="text-sm text-ink-2">{{ __('stocks.prices.text') }}</p>
                        <x-ui.field name="day" type="date" :label="__('stocks.prices.day')" :value="$today->toDateString()" required :min="\App\Http\Requests\Web\SaveStockPricesForm::EARLIEST" :max="$today->toDateString()" />
                        @php
                            $error = $errors->first("prices.{$stock->id}");
                            $old = old("prices.{$stock->id}");
                        @endphp
                        <div>
                            <label for="fiyat" class="block text-sm font-medium text-ink-2">{{ __('stocks.form.price') }}</label>
                            <input id="fiyat" name="prices[{{ $stock->id }}]" value="{{ is_string($old) ? $old : '' }}" inputmode="decimal" maxlength="20" autocomplete="off" required @if ($error) aria-invalid="true" aria-describedby="fiyat-hata" @endif
                                @class(['mt-1 block w-full rounded-[3px] border bg-sheet px-3 py-2 text-ink transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent', 'border-danger' => $error, 'border-rule-strong' => ! $error])>
                            @if ($error)<p id="fiyat-hata" class="mt-1 text-sm text-danger">{{ $error }}</p>@endif
                        </div>
                        @include('stocks.partials.confirm', ['name' => "confirm[{$stock->id}]", 'token' => session("confirm.prices.{$stock->id}")])
                        <x-ui.button>{{ __('portfolio.form.save') }}</x-ui.button>
                    </form>
                    @if ($typed !== [])
                        <section aria-labelledby="yazilan-baslik">
                            <h2 id="yazilan-baslik" class="border-b border-rule pb-2 font-serif text-base font-semibold text-ink">{{ __('stocks.prices.recent') }}</h2>
                            <ul class="figures divide-y divide-rule text-sm">
                                @foreach ($typed as $t)
                                    <li class="flex justify-between gap-3 py-1.5"><span class="text-ink-2">{{ $date($t->day) }}</span><span class="text-ink">{{ $price($t->price) }}</span></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @else
                    @php
                        $side = ['elimde' => 'opening', 'alis' => 'buy', 'satis' => 'sell', 'hak-kullan' => 'rights_buy', 'hak-sat' => 'rights_sell'][$form];
                        $rights = str_starts_with($side, 'rights_') ? $asset?->rights : null;
                        // Satışta eldeki, hak formlarında kalan hak tek tıkla yazılır.
                        $all = $side === 'sell' ? $held : ($rights['left'] ?? 0);
                    @endphp
                    <form method="POST" action="{{ route('stocks.trades.store', $stock->id) }}" class="space-y-4">
                        @csrf
                        <x-form-once />
                        <input type="hidden" name="side" value="{{ $side }}">
                        @if ($side === 'opening')
                            <p class="text-sm text-ink-2">{{ __('stocks.form.openingText') }}</p>
                        @elseif ($side !== 'buy')
                            <p class="figures text-sm text-ink-2">
                                @if ($side === 'sell')
                                    {{ __('stocks.form.held', ['lots' => $lots($held)]) }}
                                @else
                                    {{ __('stocks.rights.'.($side === 'rights_buy' ? 'useText' : 'sellText')) }}
                                    {{ $rights === null ? __('stocks.rights.nothing') : __('stocks.rights.left', ['lots' => $lots($rights['left']), 'price' => $price($rights['price']), 'date' => $date($rights['until'], 'j F Y')]) }}
                                @endif
                                @if ($all > 0 && ! $masked)
                                    <a href="{{ route('stocks.show', ['stock' => $stock->id, 'islem' => $form, 'hepsi' => 1]) }}#ekle" class="text-accent underline underline-offset-2">{{ __('stocks.form.sellAll') }}</a>
                                @endif
                            </p>
                        @endif
                        @include('stocks.partials.trade-fields', [
                            'suggest' => $all > 0 && ! $masked && request()->boolean('hepsi') ? $all : null,
                            // Süresi dolmuş hakkın kaydı bugüne yazılamaz.
                            'day' => $rights === null || $rights['open'] ? $today : \Carbon\CarbonImmutable::parse($rights['until']),
                        ])
                        <x-ui.button>{{ __('portfolio.form.submit') }}</x-ui.button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
</x-layouts.app>

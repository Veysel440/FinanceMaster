{{--
    Almadan önce dene (ADR 0042): yanda alışveriş formu; sonuçta karar cümlesi,
    dört rakam, aylara göre yük, taksit seçenekleri ve peşin fiyat karşılaştırması.
    Gizlilik modunda grafik ve tutarlar gösterilmez.
--}}
@use('App\Domain\Card\InstallmentSchedule')
@use('App\Services\Cards\InstallmentTrial')
@use('App\View\LoadChart')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\PercentText')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $chosenCard = $cards->firstWhere('id', (int) old('account_id', $input['account_id'] ?? 0)) ?? $cards->first();
    $money = fn (int $m) => MoneyFormatter::format($m, $result['currency'], $locale, $masked);
    $date = fn (string $d, string $f = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($f);
    $month = fn (string $m, string $f = 'F Y') => $date($m.'-01', $f);
    $tones = ['ok' => 'good', 'tight' => 'accent', 'short' => 'bad', 'limit' => 'bad'];
@endphp
<x-layouts.app :title="__('cards.trial.title')">
    <p class="mb-2 text-sm"><a href="{{ route('cards.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('cards.trial.back') }}</a></p>
    <x-ui.page-header :title="__('cards.trial.title')" :note="__('cards.trial.note')" />

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        {{-- Telefonda sonuç, deneme yapıldıysa formdan önce gelir. --}}
        <div @class(['min-w-0 space-y-8', 'max-lg:order-last' => $result === null || $errors->any()])>
            @if ($result === null)
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('cards.trial.start.title') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('cards.trial.start.body') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                @php
                    $c = $result['chosen'];
                    $limit = $result['limit'];
                    $base = $result['base'];
                    $cash = $result['cash'];
                @endphp
                <section aria-labelledby="sonuc-baslik" class="space-y-3">
                    <h2 id="sonuc-baslik" class="figures font-serif text-lg font-semibold text-ink">{{ $money($c['total']) }} · {{ __('cards.trial.result.count', ['count' => $c['count']]) }}</h2>
                    <p class="flex flex-wrap items-baseline gap-2 text-ink">
                        <x-ui.tag :tone="$tones[$c['verdict']]">{{ __('cards.trial.verdict.'.$c['verdict'].'.tag') }}</x-ui.tag>
                        <span>{{ __('cards.trial.verdict.'.$c['verdict'].'.body', [
                            'date' => $c['first_negative'] ? $date($c['first_negative']) : '',
                            'available' => $money(max(0, $limit['available'] ?? 0)),
                            'missing' => $money($limit === null ? 0 : $c['total'] - max(0, $limit['available'])),
                        ]) }}</span>
                    </p>
                    @if ($base['first_negative'])
                        <p class="text-sm text-ink-2">{{ __('cards.trial.verdict.planShort', ['date' => $date($base['first_negative'])]) }}</p>
                    @elseif ($c['verdict'] === 'limit' && $c['first_negative'])
                        <p class="text-sm text-ink-2">{{ __('cards.trial.verdict.short.body', ['date' => $date($c['first_negative'])]) }}</p>
                    @endif

                    <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cards.trial.result.monthly') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($c['monthly']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-2">{{ $c['first'] === $c['monthly'] ? '' : __('cards.trial.result.uneven', ['first' => $money($c['first'])]).' · ' }}{{ __('cards.trial.result.until', ['date' => $date($c['ends_on'])]) }}</dd>
                        </div>
                        <div class="rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cards.trial.result.peak') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($c['peak']['minor']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-2">{{ __('cards.trial.result.peakHint', ['month' => $month($c['peak']['month']), 'before' => $money($result['peak_before'])]) }}</dd>
                        </div>
                        <div @class(['rounded-[4px] border p-4', 'border-danger bg-danger-wash' => $c['lowest']['minor'] < 0, 'border-rule bg-sheet' => $c['lowest']['minor'] >= 0])>
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cards.trial.result.lowest') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($c['lowest']['minor']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-2">{{ __('cards.trial.result.lowestHint', ['date' => $date($c['lowest']['date']), 'before' => $money($base['lowest']['minor'])]) }}</dd>
                        </div>
                        <div @class(['rounded-[4px] border p-4', 'border-danger bg-danger-wash' => $limit && $limit['after'] < 0, 'border-rule bg-sheet' => ! $limit || $limit['after'] >= 0])>
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('cards.trial.result.limit') }}</dt>
                            @if ($limit)
                                <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($limit['after']) }}</dd>
                                <dd class="mt-0.5 text-xs text-ink-2">{{ __('cards.trial.result.limitHint', ['available' => $money($limit['available'])]) }}</dd>
                            @else
                                <dd class="mt-1 text-sm text-ink-2">{{ __('cards.trial.result.noLimit') }}</dd>
                            @endif
                        </div>
                    </dl>
                    @if ($result['max_total'])
                        <p class="text-sm text-ink-2">{{ __('cards.trial.result.'.($limit ? 'max' : 'maxNoLimit'), ['count' => $c['count'], 'amount' => $money($result['max_total'])]) }}</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.button variant="quiet" :href="route('cards.index', ['deneme' => 1]).'#taksit-baslik'">{{ __('cards.trial.result.save') }}</x-ui.button>
                        <span class="text-xs text-ink-3">{{ __('cards.trial.result.saveHint') }}</span>
                    </div>
                </section>

                @unless ($masked)
                    <figure class="rounded-[4px] border border-rule bg-sheet p-4">
                        <figcaption class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="font-serif text-lg font-semibold text-ink">{{ __('cards.trial.load.title') }}</span>
                            <span class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-2">
                                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-ink" aria-hidden="true"></span>{{ __('cards.trial.load.current') }}</span>
                                <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[2px] bg-accent" aria-hidden="true"></span>{{ __('cards.trial.load.added') }}</span>
                            </span>
                        </figcaption>
                        @php($bars = LoadChart::bars($result['months']))
                        <div class="mt-3 flex h-40 items-end gap-1" aria-hidden="true">
                            @foreach ($bars as $bar)
                                <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $month($bar['month']) }}: {{ $money($bar['current'] + $bar['added']) }}">
                                    <span class="block rounded-t-[2px] bg-accent" style="height: {{ $bar['added_height'] }}%"></span>
                                    <span @class(['block bg-ink', 'rounded-t-[2px]' => $bar['added'] === 0]) style="height: {{ $bar['current_height'] }}%"></span>
                                    <span class="mt-1 h-4 text-center text-[0.65rem] whitespace-nowrap text-ink-3">{{ $bar['label'] ? $month($bar['month'], 'M') : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('cards.trial.load.table') }}</summary>
                            <table class="figures mt-2 w-full text-xs sm:text-sm">
                                <caption class="sr-only">{{ __('cards.trial.load.caption') }}</caption>
                                <thead>
                                    <tr class="text-right text-xs text-ink-3">
                                        <th scope="col" class="py-1 text-left font-medium">{{ __('cards.trial.load.month') }}</th>
                                        <th scope="col" class="py-1 pl-2 font-medium max-sm:hidden">{{ __('cards.trial.load.current') }}</th>
                                        <th scope="col" class="py-1 pl-2 font-medium">{{ __('cards.trial.load.added') }}</th>
                                        <th scope="col" class="py-1 pl-2 font-medium">{{ __('cards.trial.load.total') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rule">
                                    @foreach ($bars as $bar)
                                        <tr class="text-right text-ink-2">
                                            <th scope="row" class="py-1 text-left font-normal whitespace-nowrap">{{ $month($bar['month'], 'M Y') }}</th>
                                            <td class="py-1 pl-2 max-sm:hidden">{{ $money($bar['current']) }}</td>
                                            <td class="py-1 pl-2">{{ $money($bar['added']) }}</td>
                                            <td class="py-1 pl-2 font-medium text-ink">{{ $money($bar['current'] + $bar['added']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </details>
                    </figure>
                @endunless

                <x-ui.sheet :title="__('cards.trial.options.title')">
                    <div class="p-4">
                        <table class="figures w-full text-sm">
                            <caption class="sr-only">{{ __('cards.trial.options.caption') }}</caption>
                            <thead>
                                <tr class="text-right text-xs text-ink-3">
                                    <th scope="col" class="pb-1 text-left font-medium">{{ __('cards.trial.options.count') }}</th>
                                    <th scope="col" class="pb-1 pl-2 font-medium">{{ __('cards.trial.options.monthly') }}</th>
                                    <th scope="col" class="pb-1 pl-2 font-medium max-sm:hidden">{{ __('cards.trial.options.peak') }}</th>
                                    <th scope="col" class="pb-1 pl-2 font-medium">{{ __('cards.trial.options.result') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-rule">
                                @foreach ($result['options'] as $o)
                                    <tr @if ($o['count'] === $c['count']) aria-current="true" @endif @class(['text-right', 'bg-accent/5 font-medium' => $o['count'] === $c['count']])>
                                        <th scope="row" class="py-2 text-left font-[inherit] text-ink">{{ $o['count'] === 1 ? __('cards.trial.result.single') : $o['count'] }}</th>
                                        <td class="py-2 pl-2 text-ink">{{ $money($o['monthly']) }}</td>
                                        <td class="py-2 pl-2 text-ink-2 max-sm:hidden">{{ $money($o['peak']['minor']) }}</td>
                                        <td class="py-2 pl-2"><x-ui.tag :tone="$tones[$o['verdict']]">{{ __('cards.trial.verdict.'.$o['verdict'].'.tag') }}</x-ui.tag></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="mt-3 text-xs text-ink-3">{{ __('cards.trial.options.'.($cash ? 'cash' : 'same')) }}</p>
                    </div>
                </x-ui.sheet>

                @if ($cash)
                    <section aria-labelledby="pesin-baslik">
                        <h2 id="pesin-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cards.trial.price.title') }}</h2>
                        <p class="figures mt-2 text-sm text-ink-2">
                            @if ($cash['extra'] > 0)
                                {{ __('cards.trial.price.'.($cash['basis_points'] === null ? 'extraHigh' : 'extra'), [
                                    'extra' => $money($cash['extra']),
                                    'percent' => PercentText::basisPoints(intdiv($cash['extra'] * 10000 + intdiv($cash['price'], 2), $cash['price'])),
                                    'rate' => PercentText::basisPoints($cash['basis_points'] ?? 0),
                                ]) }}
                            @elseif ($cash['extra'] === 0)
                                {{ __('cards.trial.price.same') }}
                            @else
                                {{ __('cards.trial.price.cheaper', ['extra' => $money(-$cash['extra'])]) }}
                            @endif
                        </p>
                    </section>
                @endif
            @endif
        </div>

        <aside class="space-y-8">
            <form method="POST" action="{{ route('cards.trial.run') }}" class="space-y-4" aria-labelledby="deneme-baslik"
                x-data="installmentPreview" data-locale="{{ $locale }}"
                data-even="{{ __('cards.form.previewEven') }}" data-uneven="{{ __('cards.form.previewUneven') }}" data-empty="{{ __('cards.form.previewEmpty') }}">
                @csrf
                <h2 id="deneme-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cards.trial.form.title') }}</h2>
                <x-ui.select name="account_id" :label="__('cards.form.card')" x-ref="card" x-on:change="update">
                    @foreach ($cards as $card)
                        <option value="{{ $card->id }}" data-currency="{{ $card->currency }}" data-cycle="{{ $card->statement_day ? 1 : 0 }}" @selected($chosenCard->is($card))>{{ $card->name }} · {{ $card->currency }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="amount" :label="__('cards.trial.form.amount', ['currency' => $chosenCard->currency])" :value="$input && ! $masked ? MoneyInput::value($input['total']) : null"
                    inputmode="decimal" autocomplete="off" required :placeholder="__('transactions.form.amountPlaceholder')" x-ref="amount" x-on:input="update" />
                <x-ui.select name="installment_count" :label="__('cards.form.count')" x-ref="count" x-on:change="update">
                    @for ($n = InstallmentSchedule::MIN_COUNT; $n <= InstallmentSchedule::MAX_COUNT; $n++)
                        <option value="{{ $n }}" @selected((int) old('installment_count', $input['count'] ?? 6) === $n)>{{ $n }}</option>
                    @endfor
                </x-ui.select>
                <p class="figures -mt-2 text-sm text-ink-2" aria-live="polite" x-text="preview">{{ __('cards.form.previewEmpty') }}</p>
                <x-ui.field name="purchase_date" type="date" :label="__('cards.trial.form.date')" :value="$input['date'] ?? $today->toDateString()" :min="$today->toDateString()" :max="$today->addMonthsNoOverflow(InstallmentTrial::MAX_MONTHS_AHEAD)->toDateString()" required />
                <x-ui.field name="cash_price" :label="__('cards.trial.form.cash')" :hint="__('cards.trial.form.cashHint')" :value="$masked || ($input['cash'] ?? null) === null ? null : MoneyInput::value($input['cash'])" inputmode="decimal" autocomplete="off" />
                <p class="text-xs text-ink-3" x-show="noCycle" x-cloak>{{ __('cards.form.noCycleHint') }}</p>
                <x-ui.button class="w-full">{{ __('cards.trial.form.submit') }}</x-ui.button>
            </form>

            <section aria-labelledby="yontem-baslik" class="text-sm">
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('cards.trial.method.title') }}</h2>
                @foreach (['cash', 'horizon', 'limit', 'rules'] as $key)
                    <p class="mt-2 text-ink-2">{{ __('cards.trial.method.'.$key) }}</p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

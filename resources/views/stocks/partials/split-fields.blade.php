{{-- Bölünme alanları ve kaydetmeden önceki sonuç (ADR 0078). $event yoksa yeni kayıt. --}}
@use('App\Domain\Stocks\StockBook')
@use('App\Http\Requests\Web\SaveStockEventForm')
@use('App\View\AssetText')
@use('App\View\MarketRateText')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $event ??= null;
    $preview = session('preview');
    // Oran on milyonda bir, yüzde beş ondalıkla yazılır: 3333333 → "33,33333".
    $percent = fn (?int $ratio) => $ratio === null ? null : str_replace('.', $locale === 'tr' ? ',' : '.', preg_replace('/\.?0+$/', '', \App\Domain\Market\DecimalText::fromScaled($ratio, 5)));
    $price = fn (int $p) => $masked ? MoneyFormatter::format(0, 'TRY', $locale, true) : MarketRateText::price($p, $locale);
    $date = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat('j F Y');
@endphp
<x-ui.field name="split_on" type="date" :label="__('stocks.split.date')" :value="($event?->split_on ?? $today)->toDateString()" required :min="SaveStockEventForm::EARLIEST" :max="$today->toDateString()" :hint="__('stocks.split.dateHint')" />
<x-ui.field name="bonus" :label="__('stocks.split.bonus').' '.__('portfolio.form.optional')" :value="$percent($event?->bonus_ratio)" inputmode="decimal" maxlength="12" autocomplete="off" :hint="__('stocks.split.bonusHint')" />
<fieldset class="space-y-4 border-l-2 border-rule-strong pl-3">
    <legend class="sr-only">{{ __('stocks.split.rightsTitle') }}</legend>
    <x-ui.field name="rights" :label="__('stocks.split.rightsRatio').' '.__('portfolio.form.optional')" :value="$percent($event?->rights_ratio)" inputmode="decimal" maxlength="12" autocomplete="off" :hint="__('stocks.split.rightsHint')" />
    <x-ui.field name="rights_price" :label="__('stocks.split.rightsPrice')" :value="$event?->rights_price === null ? null : AssetText::decimal($event->rights_price, $locale, grouped: false)" inputmode="decimal" maxlength="20" autocomplete="off" :hint="__('stocks.split.rightsPriceHint')" />
    <x-ui.field name="rights_until" type="date" :label="__('stocks.split.rightsUntil')" :value="$event?->rights_until?->toDateString()" :min="SaveStockEventForm::EARLIEST" :hint="__('stocks.split.rightsUntilHint')" />
</fieldset>
<x-ui.field name="cut" :label="__('stocks.split.cut').' '.__('portfolio.form.optional')" :value="$percent($event?->merge_ratio === null ? null : StockBook::RATIO - $event->merge_ratio)" inputmode="decimal" maxlength="12" autocomplete="off" :hint="__('stocks.split.cutHint')" />

@if (is_array($preview))
    <input type="hidden" name="confirm" value="{{ $preview['confirm'] }}">
    <section class="rounded-[4px] border border-accent bg-sheet p-4" aria-labelledby="onizleme-baslik">
        <h3 id="onizleme-baslik" class="font-serif text-base font-semibold text-ink">{{ __('stocks.split.preview') }}</h3>
        <table class="figures mt-2 w-full text-sm">
            <thead><tr class="text-xs text-ink-3"><td></td><th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('stocks.split.before') }}</th><th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('stocks.split.after') }}</th></tr></thead>
            <tbody class="divide-y divide-rule">
                @php($lots = fn (int $v) => AssetText::lots($v, $locale, $masked))
                @foreach (['quantity' => $lots, 'price' => $price, ...($preview['before']['rights'] + $preview['after']['rights'] > 0 ? ['rights' => $lots] : []), 'value' => fn (int $v) => MoneyFormatter::format($v, 'TRY', $locale, $masked)] as $row => $text)
                    <tr>
                        <th scope="row" class="py-1 text-left font-normal text-ink-2">{{ __('stocks.split.'.$row) }}</th>
                        <td class="py-1 pl-2 text-right text-ink-2">{{ $text($preview['before'][$row]) }}</td>
                        <td class="py-1 pl-2 text-right font-medium text-ink">{{ $text($preview['after'][$row]) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (filled(old('rights')))
            <p class="mt-2 text-xs text-ink-3">{{ __('stocks.split.rightsNext') }}</p>
        @endif
        @if ($preview['old'] !== [])
            <fieldset class="mt-3 border-t border-rule pt-3">
                <legend class="sr-only">{{ __('stocks.split.oldTitle') }}</legend>
                <p class="text-sm text-ink">{{ __('stocks.split.oldTitle') }}</p>
                <p class="mt-0.5 text-xs text-ink-3">{{ __('stocks.split.oldHint') }}</p>
                @foreach ($preview['old'] as $old)
                    <label class="mt-2 flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="old_prices[]" value="{{ $old['day'] }}" class="size-4 accent-accent" @checked($old['checked'])>
                        {{ $date($old['day']) }}<span class="figures ml-auto text-ink-2">{{ $price($old['price']) }}</span>
                    </label>
                @endforeach
            </fieldset>
        @endif
    </section>
@endif

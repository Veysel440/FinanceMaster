{{-- Alış/satış formunun alanları; ekleme ve düzenleme ortak kullanır. $trade yoksa yeni kayıt. --}}
@use('App\Domain\Market\MarketSymbol')
@use('App\Http\Requests\Web\SavePortfolioTradeForm')
@use('App\View\AssetText')
@use('App\View\MarketRateText')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@php
    $locale = app()->getLocale();
    $trade ??= null;
    $side = OldInput::text('side', $trade?->side ?? 'buy');
    $chosen = OldInput::text('symbol', $trade?->symbol->value ?? 'gold');
    $account = OldInput::text('account_id', $trade?->accountId());
    $quote = function (string $symbol) use ($rates, $locale): string {
        $rate = $rates[$symbol] ?? null;

        return $rate === null ? __('portfolio.quote.none') : __('portfolio.quote.'.($rate->isStale() ? 'stale' : 'current'), [
            'buy' => MarketRateText::price($rate->buy, $locale), 'sell' => MarketRateText::price($rate->sell, $locale),
            'source' => $rate->source === 'tcmb' ? __('rates.tcmb') : 'Trunçgil Finans',
            'market' => MarketRateText::time($rate->quotedAt, $locale), 'fetched' => MarketRateText::time($rate->fetchedAt, $locale),
        ]);
    };
    $groups = ['metals' => [], 'currencies' => []];
    foreach (MarketSymbol::cases() as $s) {
        $groups[$s->isCurrency() ? 'currencies' : 'metals'][] = $s;
    }
@endphp
<fieldset>
    <legend class="text-sm font-medium text-ink-2">{{ __('portfolio.form.side') }}</legend>
    <div class="mt-1 grid grid-cols-2 gap-2">
        @foreach (['buy', 'sell'] as $option)
            <label class="flex cursor-pointer items-center gap-2 rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-ink transition-colors hover:border-ink-3 has-checked:border-accent has-checked:font-medium">
                <input type="radio" name="side" value="{{ $option }}" required class="accent-accent" x-on:change="sync" @checked($side === $option)>
                {{ __('portfolio.form.'.$option) }}
            </label>
        @endforeach
    </div>
    @error('side')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
</fieldset>
<x-ui.select name="symbol" :label="__('portfolio.form.symbol')" required x-ref="symbol" x-on:change="sync">
    @foreach ($groups as $group => $symbols)
        <optgroup label="{{ __('rates.groups.'.$group) }}">
            @foreach ($symbols as $s)
                <option value="{{ $s->value }}" data-unit="{{ AssetText::unit($s) }}" data-quote="{{ $quote($s->value) }}"
                    {{-- Alırken satış, satarken alış fiyatı geçerlidir; bayat fiyat önerilmez. --}}
                    @if (isset($rates[$s->value]) && ! $rates[$s->value]->isStale()) data-buy="{{ MarketRateText::price($rates[$s->value]->sell, $locale) }}" data-sell="{{ MarketRateText::price($rates[$s->value]->buy, $locale) }}" @endif
                    @selected($chosen === $s->value)>{{ __('rates.symbols.'.$s->value) }}</option>
            @endforeach
        </optgroup>
    @endforeach
</x-ui.select>
<x-ui.field name="quantity" :label="__('portfolio.form.quantity')" :value="$trade ? AssetText::decimal($trade->quantity, $locale, grouped: false) : null" inputmode="decimal" maxlength="20" autocomplete="off" required x-ref="quantity" :hint="__('portfolio.form.quantityHint')" />
<x-ui.field name="traded_on" type="date" :label="__('portfolio.form.date')" :value="($trade?->traded_on ?? $today)->toDateString()" required :min="SavePortfolioTradeForm::EARLIEST" :max="$today->toDateString()" x-ref="date" x-on:change="sync" data-today="{{ $today->toDateString() }}" />
<x-ui.field name="price" :label="__('portfolio.form.price')" :value="$trade ? AssetText::decimal($trade->price, $locale, grouped: false) : null" inputmode="decimal" maxlength="20" autocomplete="off" x-ref="price" :hint="__('portfolio.form.priceHint')" />
<p x-ref="quote" aria-live="polite" class="figures text-xs text-ink-2">{{ $quote($chosen) }}</p>
<x-ui.field name="fee" :label="__('portfolio.form.fee').' '.__('portfolio.form.optional')" :value="$trade && $trade->fee_minor > 0 ? MoneyInput::value($trade->fee_minor) : null" inputmode="decimal" maxlength="20" autocomplete="off" :hint="__('portfolio.form.feeHint')" />
<x-ui.select name="account_id" :label="__('portfolio.form.account').' '.__('portfolio.form.optional')" :hint="__('portfolio.form.accountHint')">
    <option value="">{{ __('portfolio.form.noAccount') }}</option>
    @foreach ($accounts as $a)
        <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }}{{ $a->isArchived() ? ' ('.__('portfolio.form.archived').')' : '' }}</option>
    @endforeach
</x-ui.select>
<x-ui.field name="note" :label="__('portfolio.form.note').' '.__('portfolio.form.optional')" :value="$trade?->note" maxlength="120" autocomplete="off" />

{{-- Açılış, alış, satış ve hak alanları; ekleme ve düzenleme ortak kullanır (ADR 0078). $trade yoksa yeni kayıt. --}}
@use('App\Http\Requests\Web\SaveStockTradeForm')
@use('App\View\AssetText')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@php
    $locale = app()->getLocale();
    $trade ??= null;
    $unitPrice ??= null;
    $suggest ??= null;
    $opening = $side === 'opening';
    $rights = str_starts_with($side, 'rights_');
    $plain = fn (?int $v) => $v === null ? null : AssetText::decimal($v, $locale, grouped: false);
    $account = OldInput::text('account_id', $trade?->accountId());
@endphp
<x-ui.field name="traded_on" type="date" :label="__('portfolio.form.date')" :value="($trade?->traded_on ?? $day ?? $today)->toDateString()" required :min="SaveStockTradeForm::EARLIEST" :max="$today->toDateString()" :hint="$opening ? __('stocks.form.openingDateHint') : null" />
<x-ui.field name="quantity" :label="__('stocks.form.'.($rights ? 'rightsQuantity' : 'quantity'))" :value="$plain($trade->quantity ?? $suggest)" inputmode="decimal" maxlength="20" autocomplete="off" required />
{{-- Hak kullanımında fiyat sorulmaz: bedellinin kaydındaki kullanım fiyatıdır. --}}
@if ($side !== 'rights_buy')
    <x-ui.field name="price" :label="__('stocks.form.'.($opening ? 'dayPrice' : ($rights ? 'rightsPrice' : 'price')))" :value="$plain($unitPrice)" inputmode="decimal" maxlength="20" autocomplete="off" required :hint="$opening ? __('stocks.form.dayPriceHint') : null" />
@endif
@include('stocks.partials.confirm', ['name' => 'confirm_price', 'token' => session('confirm.price')])
@if ($opening)
    <x-ui.field name="cost" :label="__('stocks.form.cost')" :value="$trade?->cost_minor === null ? null : MoneyInput::value($trade->cost_minor)" inputmode="decimal" maxlength="20" autocomplete="off" required :hint="__('stocks.form.costHint')" />
@else
    <x-ui.field name="fee" :label="__('stocks.form.fee').' '.__('portfolio.form.optional')" :value="$trade && $trade->fee_minor > 0 ? MoneyInput::value($trade->fee_minor) : null" inputmode="decimal" maxlength="20" autocomplete="off" :hint="__('stocks.form.feeHint')" />
    <x-ui.select name="account_id" :label="__('portfolio.form.account').' '.__('portfolio.form.optional')" :hint="__('stocks.form.accountHint')">
        <option value="">{{ __('portfolio.form.noAccount') }}</option>
        @foreach ($accounts as $a)
            <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }}{{ $a->isArchived() ? ' ('.__('portfolio.form.archived').')' : '' }}</option>
        @endforeach
    </x-ui.select>
@endif
<x-ui.field name="note" :label="__('portfolio.form.note').' '.__('portfolio.form.optional')" :value="$trade?->note" maxlength="120" autocomplete="off" />

{{-- Yazılmış seviyeler (ADR 0080): son fiyata uzaklık ve o fiyattan satılsa sonuç. $money, $price, $date, $tone hisse sayfasından gelir. --}}
@use('App\Services\Stocks\StockLevels')
@use('App\View\AssetText')
@use('App\View\PortfolioView')
@php($now = $asset->price['price'])
<x-ui.sheet :title="__('stocks.levels.title')" id="seviyeler">
    @if (config('stocks.enabled'))
        <x-slot:aside><a href="{{ route('stocks.show', ['stock' => $stock->id, 'islem' => 'seviye']) }}#ekle" class="shrink-0 text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('stocks.levels.edit') }}</a></x-slot:aside>
    @endif
    <dl class="divide-y divide-rule">
        @foreach ($levels->prices as $name => $level)
            <div class="flex items-start justify-between gap-3 px-4 py-2.5">
                <dt class="min-w-0 text-sm text-ink">
                    {{ __('stocks.levels.names.'.$name) }}
                    @if ($levels->crossed($name, $now))
                        <x-ui.tag :tone="$name === 'target' ? 'good' : ($name === 'resistance' ? 'accent' : 'bad')" class="ml-1">{{ __('stocks.levels.crossed.'.$name) }}</x-ui.tag>
                    @endif
                    @if ($asset->isHeld())
                        @php($result = StockLevels::resultAt($asset, $level))
                        <span class="figures mt-0.5 block text-xs text-ink-3">{{ __('stocks.levels.sellAt') }} <span class="{{ $tone($result) }}">{{ $money(abs($result)) }} {{ __('portfolio.held.'.($result < 0 ? 'loss' : 'gain')) }}</span></span>
                    @endif
                </dt>
                <dd class="figures shrink-0 text-right text-sm font-semibold text-ink">
                    {{ $price($level) }}
                    <span class="mt-0.5 block text-xs font-normal text-ink-3">{{ AssetText::percent(PortfolioView::ratio($level - $now, $now) ?? 0, $locale) }}</span>
                </dd>
            </div>
        @endforeach
    </dl>
    <p class="border-t border-rule px-4 py-2.5 text-xs text-ink-3">{{ __('stocks.levels.note', ['date' => $date($levels->setOn, 'j F Y')]) }}@if ($levels->converted) {{ __('stocks.levels.converted') }}@endif</p>
</x-ui.sheet>

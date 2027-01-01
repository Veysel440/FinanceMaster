{{--
    Borsa hesaplayıcıları (ADR 0097). Kaydetmez; son deneme oturumda durur, adreste sayı
    görünmez. Gizlilik modunda yazılan sayılar ve tutarlar gizlenir, oranlar kalır.
--}}
@use('App\Domain\Stocks\StockMath')
@use('App\Http\Requests\Web\TryStockMathForm')
@use('App\View\AssetText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $percent = fn (int $points, bool $signed = true) => AssetText::percent($points, $locale, $signed);
    $plain = fn (string $type, ?int $v) => match (true) {
        $v === null || $masked => null,
        $type === 'money' => MoneyInput::value($v),
        $type === 'percent' => AssetText::decimal($v * 100, $locale, grouped: false),
        default => AssetText::decimal($v, $locale, grouped: false),
    };
@endphp
<x-layouts.app :title="__('stocks.calc.title')">
    @include('stocks.partials.nav')
    <x-ui.page-header :title="__('stocks.calc.title')" :note="__('stocks.calc.note')" />
    @error('kind')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="space-y-12">
        @foreach (TryStockMathForm::FIELDS as $kind => $fields)
            @php($input = $inputs[$kind])
            <section id="{{ $kind }}" aria-labelledby="{{ $kind }}-baslik" class="scroll-mt-20">
                <h2 id="{{ $kind }}-baslik" class="font-serif text-lg font-semibold text-ink">{{ __("stocks.calc.$kind.title") }}</h2>
                <p class="mt-1 max-w-prose text-sm text-ink-2">{{ __("stocks.calc.$kind.text") }}</p>
                <div class="mt-4 grid grid-cols-1 gap-8 lg:grid-cols-[20rem_minmax(0,1fr)]">
                    <form method="POST" action="{{ route('stocks.calc.run') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        @foreach ($fields as $field => [$type, $required])
                            <x-ui.field :name="$field" :label="__('stocks.calc.fields.'.$field).($required ? '' : ' '.__('stocks.calc.optional'))" :value="$plain($type, $input[$field] ?? null)" :hint="trans()->has('stocks.calc.hints.'.$field) ? __('stocks.calc.hints.'.$field) : null" inputmode="decimal" maxlength="20" autocomplete="off" :required="$required" />
                        @endforeach
                        <x-ui.button>{{ __('stocks.calc.submit') }}</x-ui.button>
                    </form>
                    @if ($input !== null)
                        <div class="min-w-0">
                            @include("stocks.calc.$kind")
                            <p class="mt-3 max-w-prose text-xs text-ink-3">{{ __("stocks.calc.$kind.limits") }}</p>
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.app>

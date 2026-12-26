{{-- Seviye formu (ADR 0080): dört alan da isteğe bağlı, boş bırakılan silinir. --}}
@use('App\Domain\Stocks\PriceLevels')
@use('App\View\AssetText')
<form method="POST" action="{{ route('stocks.levels.update', $stock->id) }}" class="space-y-4">
    @csrf
    @method('PUT')
    <p class="text-sm text-ink-2">{{ __('stocks.levels.text') }} <a href="{{ route('stocks.terms') }}" class="text-accent underline underline-offset-2">{{ __('stocks.levels.what') }}</a></p>
    @foreach (PriceLevels::NAMES as $name)
        <x-ui.field :$name :label="__('stocks.levels.names.'.$name).' (₺)'" :value="isset($levels?->prices[$name]) ? AssetText::decimal($levels->prices[$name], $locale, grouped: false) : null" inputmode="decimal" maxlength="20" autocomplete="off" :hint="__('stocks.levels.hints.'.$name)" />
    @endforeach
    <x-ui.button>{{ __('portfolio.form.save') }}</x-ui.button>
</form>

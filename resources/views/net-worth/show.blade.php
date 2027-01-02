{{-- Elle izlenen kalem (ADR 0036): değer geçmişi, yeni değer, ad ve kapanış, silme. --}}
@use('App\Http\Requests\Web\SaveNetWorthValueForm')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $item->currency, $locale, $masked);
    $date = fn ($d, string $fmt = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $current = $item->valueOn($today);
    $rows = $item->values->reverse()->values();
    $subtitle = __('networth.types.'.$item->kind->value).($item->closed_on ? ' · '.__('networth.list.closedOn', ['date' => $date($item->closed_on)]) : '');
@endphp
<x-layouts.app :title="$item->name">
    <p class="mb-2 text-sm"><a href="{{ route('net-worth.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('networth.back') }}</a></p>
    <x-ui.page-header :title="$item->name" :note="$subtitle" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <div>
                <h2 class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('networth.item.current') }}</h2>
                <p class="figures mt-1 font-serif text-3xl font-semibold break-words text-ink">{{ $current === null ? __('networth.item.none') : $money(abs($current)) }}</p>
            </div>

            <x-ui.sheet :title="__('networth.item.values')" id="degerler">
                <ul class="divide-y divide-rule">
                    @foreach ($rows as $i => $value)
                        @php($diff = isset($rows[$i + 1]) ? $value->amount_minor - $rows[$i + 1]->amount_minor : 0)
                        <li class="flex items-center justify-between gap-3 px-4 py-2">
                            <span class="text-sm text-ink-2">{{ $date($value->valued_on) }}</span>
                            <span class="flex items-center gap-2">
                                <span class="figures text-right text-ink">
                                    {{ $money($value->amount_minor) }}
                                    @if ($diff !== 0)
                                        <span class="block text-xs text-ink-3">{{ $diff > 0 ? '+' : '' }}{{ $money($diff) }}</span>
                                    @endif
                                </span>
                                @if ($rows->count() > 1)
                                    <form method="POST" action="{{ route('net-worth.values.destroy', [$item->id, $value->id]) }}" x-data="confirmSubmit" data-confirm="{{ __('networth.item.confirmDeleteValue', ['date' => $date($value->valued_on)]) }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('networth.item.deleteValue') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('networth.item.deleteValueSr', ['date' => $date($value->valued_on)]) }}</span>
                                        </button>
                                    </form>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ route('net-worth.values.store', $item->id) }}" class="space-y-4" aria-labelledby="deger-baslik">
                @csrf
                <h2 id="deger-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('networth.item.addValue') }}</h2>
                <x-ui.field name="amount" :label="__('networth.form.amount').' ('.$item->currency.')'" inputmode="decimal" autocomplete="off" required />
                <x-ui.field name="valued_on" type="date" :label="__('networth.form.valuedOn')" :value="$today->toDateString()" required :min="SaveNetWorthValueForm::EARLIEST" :max="$today->toDateString()" :hint="__('networth.item.addValueHint')" />
                <x-ui.button>{{ __('networth.item.saveValue') }}</x-ui.button>
            </form>

            <form method="POST" action="{{ route('net-worth.update', $item->id) }}" class="space-y-4" aria-labelledby="duzenle-baslik">
                @csrf
                @method('PUT')
                <h2 id="duzenle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('networth.item.edit') }}</h2>
                <x-ui.field name="name" :label="__('networth.form.name')" :value="$item->name" bag="item" maxlength="80" required />
                <x-ui.field name="closed_on" type="date" :label="__('networth.item.closedOn')" :value="$item->closed_on?->toDateString()" bag="item" :min="SaveNetWorthValueForm::EARLIEST" :max="$today->toDateString()" :hint="__('networth.item.closedOnHint')" />
                <x-ui.button variant="quiet">{{ __('networth.item.save') }}</x-ui.button>
            </form>

            <form method="POST" action="{{ route('net-worth.destroy', $item->id) }}" x-data="confirmSubmit" data-confirm="{{ __('networth.item.confirmDelete', ['name' => $item->name]) }}" x-on:submit="check">
                @csrf
                @method('DELETE')
                <x-ui.button variant="danger"><x-icon name="trash-2" :size="15" />{{ __('networth.item.delete') }}</x-ui.button>
                <p class="mt-1 px-2 text-xs text-ink-3">{{ __('networth.item.deleteHint') }}</p>
            </form>
        </aside>
    </div>
</x-layouts.app>

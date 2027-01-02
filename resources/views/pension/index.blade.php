{{-- Bireysel emeklilik (ADR 0102): sözleşmeler, yanda ekleme ya da düzeltme formu ve kurallar. --}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $money = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, $masked);
    $amount = fn (string $field) => $editing?->{$field.'_minor'} === null ? null : MoneyInput::value($editing->{$field.'_minor'});
@endphp
<x-layouts.app :title="__('pension.title')">
    <x-ui.page-header :title="__('pension.title')" :note="__('pension.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($contracts->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('pension.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('pension.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-ui.stat :label="__('pension.total')" :value="$money($contracts->sum(fn ($c) => $c->total()))" />
                    <x-ui.stat :label="__('pension.leaveToday')" :value="$money($contracts->sum(fn ($c) => $c->payout($c->rates($today))['net']))" />
                    <x-ui.stat :label="__('pension.yearly')" :value="$money($yearly['state'])" />
                </dl>
                @if ($yearly['over'] > 0)
                    <x-ui.alert tone="info">{{ __('pension.over', ['year' => $today->year, 'cap' => $money($yearly['cap']), 'over' => $money($yearly['over'])]) }}</x-ui.alert>
                @endif
                <ul aria-label="{{ __('pension.list') }}" class="space-y-4">
                    @foreach ($contracts as $c)
                        @include('pension.partials.item')
                    @endforeach
                </ul>
            @endif
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ $editing ? route('pension.update', $editing->id) : route('pension.store') }}" class="space-y-4" aria-labelledby="bes-baslik">
                @csrf
                @if ($editing)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="bes-baslik" class="scroll-mt-24 border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __($editing ? 'pension.form.titleEdit' : 'pension.form.titleNew') }}</h2>
                <p class="text-sm text-ink-2">{{ __('pension.form.note') }}</p>
                <x-ui.field name="company" :label="__('pension.form.fields.company')" :value="$editing?->company" maxlength="60" required :autofocus="$editing !== null" />
                <x-ui.field name="started_on" type="date" :label="__('pension.form.fields.started_on')" :hint="__('pension.form.startedHint')" :value="$editing?->started_on->toDateString()" min="2003-01-01" :max="$today->toDateString()" required />
                @foreach (['paid', 'savings', 'state_paid', 'state_value'] as $field)
                    <x-ui.field :name="$field" :label="__('pension.form.fields.'.$field).' (₺)'" :hint="__('pension.form.hints.'.$field)" :value="$amount($field)" inputmode="decimal" autocomplete="off" placeholder="0,00" required />
                @endforeach
                <x-ui.field name="valued_on" type="date" :label="__('pension.form.fields.valued_on')" :value="($editing?->valued_on ?? $today)->toDateString()" min="2003-01-01" :max="$today->toDateString()" required />
                <x-ui.field name="monthly" :label="__('pension.form.fields.monthly').' (₺)'" :hint="__('pension.form.hints.monthly')" :value="$amount('monthly')" inputmode="decimal" autocomplete="off" placeholder="0,00" />
                <x-ui.field name="retires_on" type="date" :label="__('pension.form.fields.retires_on')" :hint="__('pension.form.retiresHint')" :value="$editing?->retires_on?->toDateString()" min="2003-01-01" max="2099-12-31" />
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ __($editing ? 'pension.form.save' : 'pension.form.add') }}</x-ui.button>
                    @if ($editing)
                        <x-ui.button variant="link" :href="route('pension.index')">{{ __('pension.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('pension.rules.title') }}</h2>
                <p>{{ __('pension.rules.state') }}</p>
                @if ($yearly['cap'] !== null)
                    <p>{{ __('pension.rules.cap', ['year' => $today->year, 'cap' => MoneyFormatter::format($yearly['cap'], 'TRY', $locale)]) }}</p>
                @endif
                @foreach (['vesting', 'retirement', 'tax', 'missing', 'advice'] as $key)
                    <p>{{ __('pension.rules.'.$key) }}</p>
                @endforeach
                <p><a href="https://www.mevzuat.gov.tr/MevzuatMetin/1.5.4632.pdf" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('pension.rules.law') }}</a></p>
            </section>
        </aside>
    </div>
</x-layouts.app>

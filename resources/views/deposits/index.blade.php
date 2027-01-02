{{-- Vadeli hesaplar (ADR 0095, 0096): süren hesaplar, yanda ekleme, düzeltme, yenileme ya da kapatma formu ve kurallar. --}}
@use('App\Domain\Money\Currency')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $money = fn (int $minor, string $currency) => MoneyFormatter::format($minor, $currency, $locale, $masked);
    $form = $editing ?? $renewing;
    $currency = OldInput::text('currency', $editing->currency ?? 'TRY');
    [$action, $title, $submit] = match (true) {
        $editing !== null => [route('deposits.update', $editing->id), 'titleEdit', 'save'],
        $renewing !== null => [route('deposits.renew', $renewing->id), 'titleRenew', 'renew'],
        default => [route('deposits.store'), 'titleNew', 'add'],
    };
@endphp
<x-layouts.app :title="__('deposit.title')">
    <x-ui.page-header :title="__('deposit.title')" :note="__('deposit.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($open->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('deposit.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('deposit.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ($open->groupBy('currency') as $code => $group)
                        <x-ui.stat :label="__('deposit.totalPrincipal')" :value="$money($group->sum('principal_minor'), $code)" />
                        <x-ui.stat :label="__('deposit.totalNet')" :value="$money($group->sum(fn ($d) => $d->earnings()['net']), $code)" />
                    @endforeach
                </dl>
                @foreach ($over as $o)
                    <x-ui.alert tone="info" class="break-words">{{ __('deposit.over', ['bank' => $o['bank'], 'total' => $money($o['total'], 'TRY'), 'over' => $money($o['over'], 'TRY'), 'year' => $guarantee['year']]) }}</x-ui.alert>
                @endforeach
                <ul aria-label="{{ __('deposit.list') }}" class="space-y-4">
                    @foreach ($open as $d)
                        @include('deposits.partials.item')
                    @endforeach
                </ul>
            @endif

            @if ($closed->isNotEmpty())
                <details>
                    <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('deposit.closedTitle', ['count' => $closed->count()]) }}</summary>
                    <ul class="mt-3 divide-y divide-rule border-y border-rule">
                        @foreach ($closed as $d)
                            <li id="vade-{{ $d->id }}" class="flex scroll-mt-24 flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                                <span class="min-w-0 flex-1 basis-56 break-words text-ink">{{ $d->bank }}<span class="figures block text-xs text-ink-3">{{ __('deposit.closedOn', ['date' => $day($d->closed_on), 'total' => $money($d->received_minor, $d->currency)]) }} · {{ __('deposit.gain', ['amount' => $money($d->received_minor - $d->principal_minor, $d->currency)]) }}</span></span>
                                <form method="POST" action="{{ route('deposits.reopen', $d->id) }}">
                                    @csrf @method('PUT')
                                    <x-ui.button variant="link">{{ __('deposit.reopen') }}<span class="sr-only">: {{ $d->bank }}</span></x-ui.button>
                                </form>
                                @include('deposits.partials.delete')
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        <aside class="side-column space-y-8">
            @if ($closing)
                @php($mature = $closing->isMature($today))
                <form method="POST" action="{{ route('deposits.close', $closing->id) }}" class="space-y-4" aria-labelledby="vade-baslik">
                    @csrf @method('PUT')
                    <h2 id="vade-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold break-words text-ink">{{ __('deposit.form.titleClose') }}: {{ $closing->bank }}</h2>
                    @unless ($mature)
                        <p class="text-sm text-ink-2">{{ __('deposit.form.earlyNote') }}</p>
                    @endunless
                    <x-ui.field name="closed_on" type="date" :label="__('deposit.form.fields.closed_on')" :value="($mature ? $closing->matures_on : $today)->toDateString()" :min="$closing->opened_on->toDateString()" :max="$today->toDateString()" required autofocus />
                    <x-ui.field name="received" :label="__('deposit.form.fields.received').' ('.$closing->currency.')'" :hint="__('deposit.form.receivedHint')" :value="$mature && ! $masked ? MoneyInput::value($closing->total()) : null" inputmode="decimal" autocomplete="off" placeholder="0,00" required />
                    @include('deposits.partials.account', ['key' => 'to'])
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ __('deposit.form.close') }}</x-ui.button>
                        <x-ui.button variant="link" :href="route('deposits.index')">{{ __('deposit.form.cancel') }}</x-ui.button>
                    </div>
                </form>
            @else
                <form method="POST" action="{{ $action }}" class="space-y-4" aria-labelledby="vade-baslik">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @else
                        <x-form-once />
                    @endif
                    <h2 id="vade-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('deposit.form.'.$title) }}</h2>
                    @if ($renewing && ! $editing)
                        <p class="text-sm break-words text-ink-2">{{ __('deposit.form.renewNote', ['bank' => $renewing->bank]) }}</p>
                        <x-ui.field name="received" :label="__('deposit.form.fields.received').' ('.$renewing->currency.')'" :hint="__('deposit.form.receivedHint')" :value="$masked ? null : MoneyInput::value($renewing->total())" inputmode="decimal" autocomplete="off" placeholder="0,00" required autofocus />
                    @endif
                    <x-ui.field name="bank" :label="__('deposit.form.fields.bank')" :value="$form?->bank" maxlength="60" required :autofocus="$editing !== null" />
                    @if ($editing || ! $renewing)
                        <x-ui.select name="currency" :label="__('deposit.form.fields.currency')">
                            @foreach (Currency::codes() as $code)
                                <option value="{{ $code }}" @selected($currency === $code)>{{ $code }}</option>
                            @endforeach
                        </x-ui.select>
                    @endif
                    <x-ui.field name="principal" :label="__($renewing && ! $editing ? 'deposit.form.newPrincipal' : 'deposit.form.fields.principal')" :value="match (true) { $editing !== null => MoneyInput::value($editing->principal_minor), $renewing !== null && ! $masked => MoneyInput::value($renewing->total()), default => null }" inputmode="decimal" autocomplete="off" placeholder="0,00" required />
                    @include('deposits.partials.account', ['key' => $renewing && ! $editing ? 'through' : 'from'])
                    <x-ui.field name="rate" :label="__('deposit.form.fields.rate')" :value="$form === null ? null : MoneyInput::value($form->rate)" inputmode="decimal" autocomplete="off" required />
                    <x-ui.field name="opened_on" type="date" :label="__('deposit.form.fields.opened_on')" :value="($editing?->opened_on ?? $renewing?->matures_on ?? $today)->toDateString()" min="2000-01-01" :max="$today->toDateString()" required />
                    <x-ui.field name="matures_on" type="date" :label="__('deposit.form.fields.matures_on')" :hint="__('deposit.form.maturesHint')" :value="($editing?->matures_on ?? $renewing?->matures_on->addDays($renewing->days()))?->toDateString()" min="2000-01-02" required />
                    <x-ui.field name="tax_rate" :label="__('deposit.form.fields.tax_rate')" :hint="__('deposit.form.taxHint')" :value="$form?->tax_rate === null ? null : MoneyInput::value($form->tax_rate)" inputmode="decimal" autocomplete="off" />
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ __('deposit.form.'.$submit) }}</x-ui.button>
                        @if ($form)
                            <x-ui.button variant="link" :href="route('deposits.index')">{{ __('deposit.form.cancel') }}</x-ui.button>
                        @endif
                    </div>
                </form>
            @endif

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('deposit.rules.title') }}</h2>
                @foreach (['interest', 'tax', 'guarantee', 'worth', 'advice'] as $key)
                    <p>{{ __('deposit.rules.'.$key, ['year' => $guarantee['year'], 'limit' => MoneyFormatter::format($guarantee['limit'], 'TRY', $locale)]) }}</p>
                @endforeach
                <p><a href="https://www.resmigazete.gov.tr/eskiler/2025/07/20250709-6.pdf" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('deposit.rules.law') }}</a></p>
            </section>
        </aside>
    </div>
</x-layouts.app>

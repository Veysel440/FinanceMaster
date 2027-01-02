{{-- Zekât (ADR 0102): bugünkü hesap, hesaba katılan kalemler, kesinleşen yıllar, verilenler; yanda kayıt formu ve kurallar. --}}
@use('App\Models\ZakatPayment')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $money = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, $masked);
    $nameOf = fn ($p) => match ($p->source) {
        'installments' => __('networth.list.installments', ['name' => $p->name ?: __('networth.list.installmentsUnnamed')]),
        'portfolio' => __('rates.symbols.'.$p->name),
        'people' => __('networth.list.people.'.$p->type),
        default => $p->name,
    };
    $dueNow = $dueOn !== null && $dueOn->lte($today);
    $state = match (true) {
        $now['nisab'] === null => 'noPrice',
        ! $now['due'] => 'below',
        default => 'above',
    };
@endphp
<x-layouts.app :title="__('zakat.title')">
    <x-ui.page-header :title="__('zakat.title')" :note="__('zakat.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @error('record')
                <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
            @enderror
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.stat :label="__('zakat.stat.net')" :value="$money($now['net'])" />
                <x-ui.stat :label="__('zakat.stat.nisab')" :value="$now['nisab'] === null ? '—' : $money($now['nisab'])" :note="__('zakat.stat.nisabNote')" />
                <x-ui.stat :label="__('zakat.stat.amount')" :value="$now['nisab'] === null ? '—' : $money($now['amount'])" :note="__('zakat.stat.amountNote')" />
            </dl>

            <div class="space-y-2 text-sm text-ink-2">
                <p>{{ __('zakat.state.'.$state) }} {{ $dueOn === null ? __('zakat.state.noStart') : __($dueNow ? 'zakat.state.dueNow' : 'zakat.state.dueOn', ['date' => $day($dueOn)]) }}</p>
                @if ($remaining !== 0)
                    <p class="figures font-medium text-ink">{{ __($remaining > 0 ? 'zakat.state.remaining' : 'zakat.state.prepaid', ['amount' => $money(abs($remaining))]) }}</p>
                @endif
                @if ($now['missing'])
                    <p>{{ __('zakat.state.missing') }}</p>
                @elseif ($now['stale'] && $now['nisab'] !== null)
                    <p>{{ __('zakat.state.stale') }}</p>
                @endif
            </div>

            @if ($dueNow && $now['due'] && ! $now['missing'])
                <form method="POST" action="{{ route('zakat.years.store') }}">
                    @csrf
                    <x-ui.button>{{ __('zakat.record') }}</x-ui.button>
                    <p class="mt-1 text-xs text-ink-3">{{ __('zakat.recordHint') }}</p>
                </form>
            @endif

            <form method="POST" action="{{ route('zakat.settings') }}" class="space-y-4" aria-labelledby="kalemler-baslik">
                @csrf @method('PUT')
                <h2 id="kalemler-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('zakat.settings.title') }}</h2>
                <p class="text-sm text-ink-2">{{ __('zakat.settings.note') }}</p>
                <div class="max-w-xs">
                    <x-ui.field name="started_on" type="date" :label="__('zakat.settings.startedOn')" :hint="__('zakat.settings.startedHint')" :value="$started?->toDateString()" :min="$today->subYearsNoOverflow(3)->toDateString()" :max="$today->toDateString()" />
                </div>
                @foreach (['assets' => false, 'debts' => true] as $side => $debt)
                    @php($rows = array_filter($now['lines'], fn ($l) => $l->debt === $debt))
                    <x-ui.sheet :title="__('zakat.side.'.$side)" :id="'zekat-'.$side">
                        <x-slot:aside><span class="figures text-sm font-semibold text-ink">{{ $money($now[$side]) }}</span></x-slot:aside>
                        @if ($rows === [])
                            <p class="p-4 text-sm text-ink-2">{{ __('networth.list.'.($debt ? 'noDebts' : 'noAssets')) }}</p>
                        @else
                            <ul class="divide-y divide-rule">
                                @foreach ($rows as $line)
                                    <li>
                                        <label class="flex items-baseline gap-3 px-4 py-2.5">
                                            <input type="checkbox" name="counted[]" value="{{ $line->key }}" class="size-4 shrink-0 translate-y-0.5 accent-accent" @checked($line->counted)>
                                            <span class="min-w-0 flex-1 break-words text-ink">{{ $nameOf($line->position) }}<span class="block text-xs text-ink-3">{{ __('networth.types.'.($line->position->source === 'circle' ? 'circle' : $line->position->type)) }}</span></span>
                                            <span @class(['figures shrink-0', 'text-ink' => $line->counted, 'text-ink-3 line-through' => ! $line->counted])>{{ $line->minor === null ? __('networth.list.noRate') : $money($line->minor) }}</span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.sheet>
                @endforeach
                <x-ui.button>{{ __('zakat.settings.save') }}</x-ui.button>
            </form>

            @if ($years->isNotEmpty())
                <x-ui.sheet :title="__('zakat.years.title')" id="yillar">
                    <ul class="divide-y divide-rule">
                        @foreach ($years as $y)
                            <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                                <span class="min-w-0 text-ink">{{ $day($y->due_on) }}<span class="figures block text-xs text-ink-3">{{ __('zakat.years.basis', ['net' => $money($y->assets_minor - $y->debts_minor), 'date' => $day($y->recorded_on)]) }}</span></span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span class="figures text-ink">{{ $money($y->amount_minor) }}</span>
                                    <form method="POST" action="{{ route('zakat.years.destroy', $y->id) }}" x-data="confirmSubmit" data-confirm="{{ __('zakat.years.confirm') }}" x-on:submit="check">
                                        @csrf @method('DELETE')
                                        <x-ui.button variant="danger">{{ __('zakat.delete') }}<span class="sr-only">: {{ $day($y->due_on) }}</span></x-ui.button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif

            <x-ui.sheet :title="__('zakat.payments.title')" id="verilenler">
                @if ($payments->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('zakat.payments.empty') }}</p>
                @else
                    <ul class="divide-y divide-rule">
                        @foreach ($payments as $p)
                            <li class="flex items-center justify-between gap-3 px-4 py-2.5">
                                <span class="min-w-0 break-words text-ink">{{ __('zakat.kinds.'.$p->kind) }}<span class="block text-xs text-ink-3">{{ implode(' · ', array_filter([$day($p->paid_on), $p->expense?->account?->name, $p->note])) }}</span></span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <span class="figures text-ink">{{ $money($p->amount_minor) }}</span>
                                    <form method="POST" action="{{ route('zakat.payments.destroy', $p->id) }}" x-data="confirmSubmit" data-confirm="{{ __($p->expense === null ? 'zakat.payments.confirm' : 'zakat.payments.confirmLinked') }}" x-on:submit="check">
                                        @csrf @method('DELETE')
                                        <x-ui.button variant="danger">{{ __('zakat.delete') }}<span class="sr-only">: {{ __('zakat.kinds.'.$p->kind) }}, {{ $day($p->paid_on) }}</span></x-ui.button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($paymentCount > $payments->count())
                        <p class="border-t border-rule px-4 py-2.5"><x-ui.button variant="link" :href="route('zakat.index', ['hepsi' => 1]).'#verilenler'">{{ __('zakat.payments.all', ['count' => $paymentCount]) }}</x-ui.button></p>
                    @endif
                @endif
            </x-ui.sheet>
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ route('zakat.payments.store') }}" class="space-y-4" aria-labelledby="ver-baslik">
                @csrf
                <x-form-once />
                <h2 id="ver-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('zakat.pay.title') }}</h2>
                <p class="text-sm text-ink-2">{{ __('zakat.pay.note') }}</p>
                <x-ui.select name="kind" :label="__('zakat.pay.fields.kind')">
                    @foreach (ZakatPayment::KINDS as $kind)
                        <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ __('zakat.kinds.'.$kind) }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="amount" :label="__('zakat.pay.fields.amount').' (₺)'" inputmode="decimal" autocomplete="off" placeholder="0,00" required />
                <x-ui.field name="paid_on" type="date" :label="__('zakat.pay.fields.paid_on')" :value="$today->toDateString()" min="2000-01-01" :max="$today->toDateString()" required />
                @if ($accounts->isNotEmpty())
                    <x-ui.select name="account_id" :label="__('zakat.pay.fields.account_id')" :hint="__('zakat.pay.accountHint')">
                        <option value="">{{ __('zakat.pay.noAccount') }}</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->id }}" @selected((string) old('account_id') === (string) $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </x-ui.select>
                @endif
                <x-ui.field name="note" :label="__('zakat.pay.fields.note')" maxlength="120" />
                <x-ui.button>{{ __('zakat.pay.save') }}</x-ui.button>
            </form>

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('zakat.rules.title') }}</h2>
                @foreach (['nisab', 'year', 'debts', 'receivables', 'jewellery', 'needs', 'shares', 'interest', 'who', 'limits'] as $key)
                    <p>{{ __('zakat.rules.'.$key) }}</p>
                @endforeach
                <p><a href="https://fetva.diyanet.gov.tr" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('zakat.rules.source') }}</a></p>
            </section>
        </aside>
    </div>
</x-layouts.app>

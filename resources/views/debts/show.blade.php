{{-- Kişiyle borç (ADR 0043): kalan, geri ödemeler, düzenleme. Gizlilik modunda ad ve not yazılmaz. --}}
@use('App\Http\Requests\Web\SaveDebtForm')
@use('App\View\DebtText')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $debt->currency, $locale, $masked);
    $date = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $remaining = $debt->remaining();
    $account = OldInput::text('account_id');
    $name = DebtText::person($debt->person);
@endphp
<x-layouts.app :title="$name">
    <p class="mb-2 text-sm"><a href="{{ route('debts.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('debts.back') }}</a></p>
    <x-ui.page-header :title="$name" :note="__('debts.person.'.$debt->direction.'On', ['date' => $date($debt->opened_on), 'amount' => $money($debt->amount_minor)])" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <div>
                <h2 class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('debts.person.remaining') }}</h2>
                <p class="figures mt-1 font-serif text-3xl font-semibold break-words text-ink">{{ $money($remaining) }}</p>
                <p class="mt-1 text-sm text-ink-2">
                    @if ($remaining === 0)
                        {{ __('debts.person.settled') }}
                    @else
                        {{ $debt->due_on ? __('debts.people.due', ['date' => $date($debt->due_on)]) : __('debts.people.noDue') }}
                        @if ($debt->due_on?->lessThan($today->toDateString()))
                            <x-ui.tag tone="bad" class="ml-1">{{ __('debts.people.overdue') }}</x-ui.tag>
                        @endif
                    @endif
                    @if ($debt->transfer_id) · {{ __('debts.person.linked') }}@endif
                </p>
                @if ($debt->note && ! $masked)
                    <p class="mt-2 text-sm break-words text-ink-2">{{ $debt->note }}</p>
                @endif
            </div>

            <x-ui.sheet :title="__('debts.person.payments')" id="odemeler">
                @if ($debt->payments->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('debts.person.noPayments') }}</p>
                @else
                    <ul class="divide-y divide-rule">
                        @foreach ($debt->payments->reverse() as $payment)
                            <li class="flex items-center justify-between gap-3 px-4 py-2">
                                <span class="text-sm text-ink-2">{{ $date($payment->paid_on) }}@if ($payment->transfer_id)<span class="block text-xs text-ink-3">{{ __('debts.person.linked') }}</span>@endif</span>
                                <span class="flex items-center gap-2">
                                    <span class="figures text-ink">{{ $money($payment->amount_minor) }}</span>
                                    <form method="POST" action="{{ route('debts.payments.destroy', [$debt->id, $payment->id]) }}" x-data="confirmSubmit" data-confirm="{{ __('debts.person.confirmDeletePayment') }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('debts.person.deletePayment') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('debts.person.deletePaymentSr', ['date' => $date($payment->paid_on)]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>
        </div>

        <aside class="side-column space-y-8">
            @if ($remaining > 0)
                <form method="POST" action="{{ route('debts.pay', $debt->id) }}" class="space-y-4" aria-labelledby="odeme-baslik">
                    @csrf
                    <x-form-once />
                    <h2 id="odeme-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.person.'.($debt->isLent() ? 'payLent' : 'payBorrowed')) }}</h2>
                    <x-ui.field name="amount" :label="__('debts.person.amount').' ('.$debt->currency.')'" :value="$masked ? null : MoneyInput::value($remaining)" inputmode="decimal" autocomplete="off" required />
                    <x-ui.field name="paid_on" type="date" :label="__('debts.person.date')" :value="$today->toDateString()" required :min="$debt->opened_on->toDateString()" :max="$today->toDateString()" />
                    <x-ui.select name="account_id" :label="__('debts.person.account').' '.__('debts.person.optional')" :hint="__('debts.person.accountHint')">
                        <option value="">{{ __('debts.person.noAccount') }}</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->id }}" @selected($account === (string) $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button class="w-full">{{ __('debts.person.paySubmit') }}</x-ui.button>
                </form>
            @endif

            <section aria-labelledby="duzenle-baslik" class="space-y-4">
                <h2 id="duzenle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.person.edit') }}</h2>
                @if ($masked)
                    <p class="text-sm text-ink-2">{{ __('debts.person.editHidden') }}</p>
                @else
                    <form method="POST" action="{{ route('debts.update', $debt->id) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.field name="person" :label="__('debts.person.name')" :value="$debt->person" maxlength="80" autocomplete="off" required />
                        <x-ui.field name="due_on" type="date" :label="__('debts.person.due').' '.__('debts.person.optional')" :value="$debt->due_on?->toDateString()" :min="$debt->opened_on->toDateString()" :max="SaveDebtForm::LATEST" :hint="__('debts.person.dueHint')" />
                        <x-ui.field name="note" :label="__('debts.person.note').' '.__('debts.person.optional')" :value="$debt->note" maxlength="120" autocomplete="off" />
                        <p class="text-xs text-ink-3">{{ __('debts.person.editHint') }}</p>
                        <x-ui.button variant="quiet">{{ __('debts.person.save') }}</x-ui.button>
                    </form>
                @endif
            </section>

            <form method="POST" action="{{ route('debts.destroy', $debt->id) }}" x-data="confirmSubmit" data-confirm="{{ __('debts.person.confirmDelete') }}" x-on:submit="check">
                @csrf
                @method('DELETE')
                <x-ui.button variant="danger"><x-icon name="trash-2" :size="15" />{{ __('debts.person.delete') }}</x-ui.button>
                <p class="mt-1 px-2 text-xs text-ink-3">{{ __('debts.person.deleteHint') }}</p>
            </form>
        </aside>
    </div>
</x-layouts.app>

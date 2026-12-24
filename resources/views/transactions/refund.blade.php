{{--
    Harcamanın tam ya da kısmi iadesi (ADR 0071). JavaScript olmadan çalışır.
    İade zaten gelir olarak kayıtlıysa o kayıt seçilir; para iki kez girmez.
--}}
@php
    use App\View\MoneyInput;
    $tx = $transaction;
    $code = $tx->amount->currency->value;
    $chosen = \App\View\OldInput::text('income_transaction_id', null);
@endphp
<x-layouts.app :title="__('web.refund.title')">
    <x-ui.page-header :title="__('web.refund.title')" :note="__('web.refund.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <dl class="mb-6 grid max-w-xl grid-cols-2 gap-4 text-sm">
        <div class="min-w-0"><dt class="text-ink-3">{{ $tx->date->translatedFormat('j F Y') }}</dt><dd class="mt-1 break-words text-ink">{{ $tx->description ?: $tx->category?->name }}</dd></div>
        <div><dt class="text-ink-3">{{ __('web.refund.remaining') }}</dt><dd class="mt-1 text-ink"><x-ui.amount :minor="$remaining" :currency="$code" /> / <x-ui.amount :minor="$tx->amount->minor" :currency="$code" /></dd></div>
    </dl>

    <form method="POST" action="{{ route('transactions.refund.store', $tx->id) }}" class="max-w-xl space-y-5">
        @csrf
        <x-form-once />

        @if ($incomes->isNotEmpty())
            <x-ui.select name="income_transaction_id" :label="__('web.refund.income')" :hint="__('web.refund.incomeHint')">
                <option value="">{{ __('web.refund.incomeNone') }}</option>
                @foreach ($incomes as $income)
                    <option value="{{ $income->id }}" @selected($chosen === (string) $income->id)>{{ $income->date->translatedFormat('j F Y') }} · {{ \App\View\MoneyFormatter::format($income->amount->minor, $code, app()->getLocale(), \App\View\Privacy::enabled()) }}@if ($income->description) · {{ $income->description }}@endif</option>
                @endforeach
            </x-ui.select>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-ui.field name="amount" :label="__('web.refund.amount')" :value="\App\View\Privacy::enabled() ? null : MoneyInput::value($remaining)" inputmode="decimal" autocomplete="off"
                :hint="__('web.transactions.currencyHint', ['currency' => $code])" />
            <x-ui.field name="date" type="date" :label="__('web.refund.date')" :value="$date" :min="$tx->date->toDateString()" />
        </div>

        <div class="flex flex-wrap items-center gap-3 border-t border-rule pt-4">
            <x-ui.button>{{ __('web.refund.submit') }}</x-ui.button>
            <x-ui.button variant="link" :href="route('transactions.index')">{{ __('transactions.form.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>

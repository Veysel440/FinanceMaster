{{--
    Kayıt fişi: yeni işlem ya da düzeltme. JavaScript olmadan çalışır. Yeni
    kayıt tek kullanımlık belirteçle gönderilir (çift tıklama iki kayıt açmaz).
    Taksit kaydında tutar, tarih, tür ve hesap plandan yönetilir; alanlar kilitli.
--}}
@php
    $tx = $transaction;
    $reversed = (bool) $tx?->reversals()->exists();
    $locked = $reversed || $tx?->managedBy() !== null;
    $type = old('type', $defaults['type']);
    $currencyOf = $accounts->pluck('currency', 'id');
    // Mutabakattan gelindi: kaydedince o hesabın mutabakatına dönülür.
    $reconciling = request()->integer('mutabakat') ?: (int) old('mutabakat');
    $accountId = (int) old('account_id', $defaults['account_id']);
@endphp
<x-layouts.app :title="$tx ? __('transactions.form.editTitle') : __('transactions.form.title')">
    <x-ui.page-header :title="$tx ? __('transactions.form.editTitle') : __('transactions.form.title')" :note="$tx ? __('transactions.form.number', ['id' => $tx->id]) : __('transactions.form.shortcutHint')" :note-class="$tx ? '' : 'max-lg:hidden'" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    @if ($accounts->isEmpty() && ! $tx)
        <x-ui.alert tone="info">
            {{ __('web.transactions.needAccount') }}
            <a href="{{ route('accounts.index') }}#hesap-baslik" class="font-medium underline">{{ __('accounts.accountForm.createTitle') }}</a>
        </x-ui.alert>
    @else
        <form method="POST" action="{{ $tx ? route('transactions.update', $tx->id) : route('transactions.store') }}" class="max-w-xl space-y-5" x-data="transactionForm" x-on:input="left" x-on:change="left" x-on:click="splitClick" data-hint="{{ __('web.transactions.currencyHint') }}">
            @csrf
            @if ($tx)
                @method('PUT')
            @else
                <x-form-once />
            @endif

            @if ($reconciling > 0)
                <input type="hidden" name="mutabakat" value="{{ $reconciling }}">
            @endif

            @if ($locked)
                <x-ui.alert tone="info">{{ __('web.transactions.'.($reversed ? 'reversedLocked' : match (true) { $tx->loan_id !== null => 'loanLocked', $tx->term_deposit_id !== null => 'depositLocked', $tx->zakat_payment_id !== null => 'zakatLocked', default => 'installmentLocked' })) }}</x-ui.alert>
                <input type="hidden" name="type" value="{{ $tx->type }}">
                <input type="hidden" name="amount" value="{{ \App\View\MoneyInput::value($tx->amount->minor) }}">
                <input type="hidden" name="date" value="{{ $tx->date->toDateString() }}">
            @endif

            <fieldset @disabled($locked)>
                <legend class="text-sm font-medium text-ink-2">{{ __('transactions.form.typeLegend') }}</legend>
                <div class="mt-1 inline-flex rounded-[3px] border border-rule-strong p-0.5">
                    @foreach (['expense', 'income'] as $option)
                        <label class="cursor-pointer rounded-[2px] px-4 py-1.5 text-sm text-ink-2 has-checked:bg-ink has-checked:text-paper has-focus-visible:outline-2 has-focus-visible:outline-accent">
                            <input type="radio" name="{{ $locked ? 'type_view' : 'type' }}" value="{{ $option }}" class="sr-only" @checked($type === $option)>
                            {{ __('transactions.form.'.$option) }}
                        </label>
                    @endforeach
                </div>
                @error('type')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @if ($locked)
                    <div>
                        <p class="text-sm font-medium text-ink-2">{{ __('transactions.form.account') }}</p>
                        <p class="mt-1 text-ink">{{ $tx->account?->name }}</p>
                    </div>
                @else
                    <x-ui.select name="account_id" :label="__('transactions.form.account')" x-ref="account" x-on:change="sync">
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" data-currency="{{ $account->currency }}" @selected($accountId === $account->id)>{{ $account->name }} · {{ $account->currency }}</option>
                        @endforeach
                    </x-ui.select>
                @endif
                <x-ui.field name="amount" :label="__('web.transactions.amount')" :value="$tx ? \App\View\MoneyInput::value($tx->amount->minor) : null"
                    inputmode="decimal" autocomplete="off" required :placeholder="__('transactions.form.amountPlaceholder')"
                    :hint="__('web.transactions.currencyHint', ['currency' => $tx?->currency ?? ($currencyOf[$accountId] ?? '')])"
                    :disabled="$locked" :autofocus="! $tx" />
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.select name="category_id" :label="__('transactions.form.category')" required>
                    <option value="">{{ __('transactions.form.categoryPlaceholder') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(\App\View\OldInput::text('category_id', $tx?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="date" type="date" :label="__('transactions.form.date')" :value="$defaults['date']" required :disabled="$locked" />
            </div>

            @include('transactions._splits')

            @php($expenseClass = \App\View\OldInput::text('expense_class', $tx?->expense_class))
            <details @if ($expenseClass !== '' || $errors->has('expense_class')) open @endif>
                <summary class="cursor-pointer text-sm text-ink-2">{{ __('expenses.formSummary') }}</summary>
                <div class="mt-2">
                    <x-ui.select name="expense_class" :label="__('expenses.formLabel')" :hint="__('expenses.formHint')">
                        <option value="">{{ __('expenses.formDefault') }}</option>
                        @foreach (\App\Domain\Expense\ExpenseClass::cases() as $class)
                            <option value="{{ $class->value }}" @selected($expenseClass === $class->value)>{{ __('expenses.classes.'.$class->value) }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </details>

            @include('projects._select', ['selected' => $defaults['project_id']])

            @include('transactions._fuel')

            <x-ui.field name="description" :label="__('transactions.form.description').' '.__('transactions.form.optional')" :value="$tx?->description" maxlength="255" :placeholder="__('transactions.form.descriptionPlaceholder')" />

            <div class="flex flex-wrap items-center gap-3 border-t border-rule pt-4">
                <x-ui.button>{{ $tx ? __('transactions.form.update') : __('transactions.form.submit') }}</x-ui.button>
                @unless ($tx)
                    <x-ui.button variant="quiet" name="another" value="1">{{ __('web.transactions.saveAndNew') }}</x-ui.button>
                @endunless
                <x-ui.button variant="link" :href="$reconciling > 0 ? route('accounts.reconcile', $reconciling) : route('transactions.index')">{{ __('transactions.form.cancel') }}</x-ui.button>
                @if ($tx?->type === 'expense')
                    <x-ui.button variant="link" :href="route('warranties.index', ['islem' => $tx->id]).'#urun-baslik'">{{ __('warranty.track') }}</x-ui.button>
                @endif
                @if ($landlord)
                    <x-ui.button variant="link" :href="route('rent-tax.index', ['islem' => $tx->id]).'#gider-ekle'">{{ __('rentTax.expenses.track') }}</x-ui.button>
                @endif
            </div>
        </form>
    @endif
</x-layouts.app>

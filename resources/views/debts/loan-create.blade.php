{{-- Kredi ekleme (ADR 0043). Faiz oranı sorulmaz. --}}
@use('App\Domain\Debt\LoanSchedule')
@use('App\Http\Requests\Web\SaveDebtForm')
@use('App\Http\Requests\Web\SaveLoanForm')
@use('App\View\OldInput')
@php
    $deposit = OldInput::text('deposit_account_id');
    $replaces = OldInput::text('replaces_id');
    $hasMore = $errors->hasAny(['opened_on', 'deposit_account_id', 'replaces_id', 'category_id']) || $deposit !== '' || $replaces !== '' || old('post_past') || $replaceable->isNotEmpty();
@endphp
<x-layouts.app :title="__('debts.loan.title')">
    <p class="mb-2 text-sm"><a href="{{ route('debts.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('debts.back') }}</a></p>
    <x-ui.page-header :title="__('debts.loan.title')" :note="__('debts.loan.intro')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,36rem)_minmax(0,20rem)]">
        <form method="POST" action="{{ route('loans.store') }}" class="space-y-4">
            @csrf
            <x-form-once />
            <x-ui.field name="name" :label="__('debts.loan.name')" maxlength="80" autocomplete="off" required :placeholder="__('debts.loan.namePlaceholder')" />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.field name="amount" :label="__('debts.loan.amount')" inputmode="decimal" autocomplete="off" required />
                <x-ui.field name="installment" :label="__('debts.loan.installment')" inputmode="decimal" autocomplete="off" required :hint="__('debts.loan.installmentHint')" />
                <x-ui.field name="installment_count" type="number" :label="__('debts.loan.count')" min="1" :max="LoanSchedule::MAX_COUNT" inputmode="numeric" required />
                <x-ui.field name="first_due_on" type="date" :label="__('debts.loan.firstDue')" required :min="SaveDebtForm::EARLIEST" :max="$today->addMonthsNoOverflow(SaveLoanForm::MAX_MONTHS_AHEAD)->toDateString()" />
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @include('debts.partials.loan-account', ['loan' => null])
            </div>
            <details class="rounded-[4px] border border-rule px-4 py-3" @if ($hasMore) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-ink-2 hover:text-ink">{{ __('debts.loan.more') }}</summary>
                <div class="mt-4 space-y-4">
                    @if ($replaceable->isNotEmpty())
                        <x-ui.select name="replaces_id" :label="__('debts.loan.replaces')" :hint="__('debts.loan.replacesHint')">
                            <option value="">{{ __('debts.loan.noReplaces') }}</option>
                            @foreach ($replaceable as $item)
                                <option value="{{ $item->id }}" @selected($replaces === (string) $item->id)>{{ $item->name }} · {{ $item->currency }}</option>
                            @endforeach
                        </x-ui.select>
                    @endif
                    <div>
                        <label class="flex items-start gap-2 text-sm text-ink">
                            <input type="checkbox" name="post_past" value="1" class="mt-0.5 accent-accent" aria-describedby="gecmis-ipucu" @checked(old('post_past'))>
                            {{ __('debts.loan.postPast') }}
                        </label>
                        <p id="gecmis-ipucu" class="mt-1 text-xs text-ink-3">{{ __('debts.loan.postPastHint') }}</p>
                    </div>
                    <x-ui.select name="deposit_account_id" :label="__('debts.loan.deposit')" :hint="__('debts.loan.depositHint')">
                        <option value="">{{ __('debts.loan.noDeposit') }}</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a->id }}" @selected($deposit === (string) $a->id)>{{ $a->name }} · {{ $a->currency }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="opened_on" type="date" :label="__('debts.loan.opened').' '.__('debts.person.optional')" :min="SaveDebtForm::EARLIEST" :max="$today->toDateString()" :hint="__('debts.loan.openedHint')" />
                </div>
            </details>
            <x-ui.button>{{ __('debts.loan.submit') }}</x-ui.button>
        </form>

        <section aria-labelledby="ne-olur-baslik" class="text-sm">
            <h2 id="ne-olur-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('debts.loan.what') }}</h2>
            <p class="mt-2 text-ink-2">{{ __('debts.loan.whatPost') }}</p>
            <p class="mt-2 text-ink-2">{{ __('debts.loan.whatPlan') }}</p>
        </section>
    </div>
</x-layouts.app>

{{--
    Hesaplar: bakiye defteri, arşiv, son transferler; yanda transfer ve hesap
    formları. Bakiyeler sunucuda hareketlerden hesaplanır. Formlar JavaScript
    olmadan çalışır; Alpine yalnızca kolaylık ekler (para birimi farklıysa giren
    tutarı sorma, kart alanlarını gösterme).
--}}
@php
    $typeKeys = ['cash' => 'cash', 'bank' => 'bank', 'credit_card' => 'creditCard', 'savings' => 'savings'];
    $today = \App\Support\BusinessDate::todayString();
    $currencies = \App\Domain\Money\Currency::codes();
    $form = $editing;
    $isCard = old('type', $form?->type) === 'credit_card';
@endphp
<x-layouts.app :title="__('accounts.title')">
    <x-ui.page-header :title="__('accounts.title')" :note="__('accounts.note')" />

    @foreach (['form', 'transfer'] as $bag)
        @error($bag)
            <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
        @enderror
    @endforeach

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            <x-ui.sheet :title="__('accounts.balances.title')" id="bakiyeler">
                @if ($totals !== [])
                    <x-slot:aside>
                        <span class="text-sm text-ink-2">
                            <span class="sr-only">{{ __('web.accounts.totals') }}:</span>
                            @foreach ($totals as $code => $minor)
                                @if (! $loop->first) · @endif
                                <x-ui.amount :minor="$minor" :currency="$code" @class(['text-danger' => $minor < 0]) />
                            @endforeach
                        </span>
                    </x-slot:aside>
                @endif

                @if ($active->isEmpty())
                    <div class="p-4">
                        <p class="font-serif text-lg text-ink">{{ __('accounts.balances.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('accounts.balances.emptyHint') }}</p>
                    </div>
                @else
                    <ul class="divide-y divide-rule">
                        @foreach ($active as $account)
                            @php($balance = $account->balance->minor)
                            <li @if ($editing?->id === $account->id) aria-current="true" @endif @class(['grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-4 py-3.5 sm:flex', 'bg-paper-2' => $editing?->id === $account->id])>
                                <div class="row-span-2 min-w-0 flex-1">
                                    <a href="{{ url('/transactions?hesap='.$account->id) }}" class="group inline-flex items-baseline gap-1.5 font-medium text-ink hover:text-accent">
                                        <span class="break-words">{{ $account->name }}</span>
                                        <x-icon name="arrow-right" :size="13" class="text-ink-3 opacity-0 transition-opacity group-hover:opacity-100" />
                                    </a>
                                    <span class="mt-0.5 flex items-center gap-2 text-xs text-ink-3">
                                        {{ __('accounts.types.'.$typeKeys[$account->type]) }} · {{ $account->currency }}
                                        @if ($account->isCreditCard() && $balance < 0)
                                            <x-ui.tag tone="bad">{{ __('accounts.balances.debt') }}</x-ui.tag>
                                        @endif
                                    </span>
                                    <span class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-ink-3">
                                        @if (isset($reconciled[$account->id]) && ! isset($reconciling[$account->id]))
                                            <span>{{ __('reconcile.badge', ['date' => \Carbon\CarbonImmutable::parse($reconciled[$account->id])->locale(app()->getLocale())->translatedFormat('j M Y')]) }}</span>
                                        @endif
                                        <a href="{{ route('accounts.reconcile', $account->id) }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __(isset($reconciling[$account->id]) ? 'reconcile.running' : 'reconcile.open') }}<span class="sr-only">: {{ $account->name }}</span></a>
                                    </span>
                                </div>
                                <span class="text-right">
                                    <x-ui.amount :minor="$balance" :currency="$account->currency" @class(['block font-serif text-lg font-semibold', 'text-danger' => $balance < 0]) />
                                    @if ($account->upcoming->minor !== 0)
                                        <span class="figures block text-xs text-ink-3" title="{{ __('accounts.balances.upcomingHint') }}">
                                            {{ __('accounts.balances.upcoming', ['amount' => \App\View\MoneyFormatter::format($account->upcoming->minor, $account->currency, app()->getLocale(), \App\View\Privacy::enabled())]) }}
                                        </span>
                                    @endif
                                </span>
                                <span class="flex gap-0.5 justify-self-end">
                                    <a href="{{ route('accounts.index', ['duzenle' => $account->id]) }}#hesap-baslik" title="{{ __('accounts.balances.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('accounts.balances.editItem', ['name' => $account->name]) }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('accounts.destroy', $account->id) }}" x-data="confirmSubmit" data-confirm="{{ __('accounts.toast.confirmRemoveAccount', ['name' => $account->name]) }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('accounts.balances.remove') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="archive" :size="15" /><span class="sr-only">{{ __('accounts.balances.removeItem', ['name' => $account->name]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>

            @if ($archived->isNotEmpty())
                <x-ui.sheet :title="__('accounts.archived.title')" id="arsiv">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('accounts.archived.note') }}</p>
                    <ul class="divide-y divide-rule">
                        @foreach ($archived as $account)
                            <li class="flex items-center gap-4 px-4 py-3 text-ink-2">
                                <span class="min-w-0 flex-1 truncate">{{ $account->name }}</span>
                                <x-ui.amount :minor="$account->balance->minor" :currency="$account->currency" class="text-sm" />
                                <form method="POST" action="{{ route('accounts.restore', $account->id) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-[3px] p-1.5 text-xs text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="archive-restore" :size="15" />{{ __('accounts.archived.restore') }}<span class="sr-only">: {{ $account->name }}</span>
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif

            <x-ui.sheet :title="__('accounts.transfers.title')" id="transferler">
                @if ($transfers->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('accounts.transfers.empty') }}</p>
                @else
                    <ul class="margin-rule pl-3">
                        @foreach ($transfers as $transfer)
                            @php($debt = $debts[$transfer->id] ?? null)
                            @php($outside = __(match ($debt['kind'] ?? null) { null => 'portfolio.title', 'circle' => 'circle.title', 'deposit' => 'deposit.title', default => 'debts.title' }))
                            <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 border-b border-rule py-2.5 pr-4 pl-4 last:border-0 sm:flex">
                                <time datetime="{{ $transfer->date->toDateString() }}" class="figures w-16 shrink-0 text-xs text-ink-3">{{ $transfer->date->translatedFormat('j M') }}</time>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm break-words text-ink">{{ $transfer->fromAccount->name ?? $outside }} → {{ $transfer->toAccount->name ?? $outside }}</span>
                                    @if ($transfer->isExchange())
                                        <span class="figures block text-xs text-ink-3">{{ \App\View\MoneyFormatter::rate($transfer->amount, $transfer->to_amount, app()->getLocale()) }}</span>
                                    @endif
                                    @if ($transfer->description)
                                        <span class="block text-xs break-words text-ink-3">{{ $transfer->description }}</span>
                                    @endif
                                </span>
                                <span class="col-start-2 row-start-1 shrink-0 text-right text-sm">
                                    <x-ui.amount :minor="$transfer->amount->minor" :currency="$transfer->amount->currency->value" />
                                    @if ($transfer->isExchange())
                                        <span class="block">→ <x-ui.amount :minor="$transfer->to_amount->minor" :currency="$transfer->to_amount->currency->value" /></span>
                                    @endif
                                </span>
                                <span class="col-start-2 row-start-2 justify-self-end">
                                @if (isset($portfolio[$transfer->id]))
                                    <a href="{{ route('portfolio.edit', $portfolio[$transfer->id]) }}" title="{{ __('accounts.transfers.portfolioHint') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('accounts.transfers.portfolioHint') }}</span>
                                    </a>
                                @elseif (($debt['kind'] ?? null) === 'circle')
                                    <a href="{{ route('circles.index') }}#gun-{{ $debt['id'] }}" title="{{ __('accounts.transfers.circleHint') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('accounts.transfers.circleHint') }}</span>
                                    </a>
                                @elseif (($debt['kind'] ?? null) === 'deposit')
                                    <a href="{{ route('deposits.index') }}#vade-{{ $debt['id'] }}" title="{{ __('accounts.transfers.depositHint') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('accounts.transfers.depositHint') }}</span>
                                    </a>
                                @elseif ($debt !== null)
                                    <a href="{{ route($debt['kind'] === 'loan' ? 'loans.show' : 'debts.show', $debt['id']) }}" title="{{ __('accounts.transfers.debtHint') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('accounts.transfers.debtHint') }}</span>
                                    </a>
                                @elseif (isset($autosave[$transfer->id]))
                                    <a href="{{ url('/goals') }}" title="{{ __('accounts.transfers.autosaveHint') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="repeat" :size="15" /><span class="sr-only">{{ __('accounts.transfers.autosave') }}: {{ __('accounts.transfers.autosaveHint') }}</span>
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('transfers.destroy', $transfer->id) }}" x-data="confirmSubmit" data-confirm="{{ __('accounts.toast.confirmDeleteTransfer') }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('accounts.transfers.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('accounts.transfers.deleteItem') }}</span>
                                        </button>
                                    </form>
                                @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ route('transfers.store') }}" class="space-y-4" aria-labelledby="transfer-baslik" x-data="transferForm">
                @csrf
                <x-form-once />
                <h2 id="transfer-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('accounts.transferForm.title') }}</h2>
                @if ($active->count() < 2)
                    <p class="text-sm text-ink-2">{{ __('accounts.transferForm.needTwo') }}</p>
                @else
                    <x-ui.select name="from_account_id" :label="__('accounts.transferForm.from')" required x-ref="from" x-on:change="sync">
                        <option value="">{{ __('accounts.transferForm.chooseAccount') }}</option>
                        @foreach ($active as $account)
                            <option value="{{ $account->id }}" data-currency="{{ $account->currency }}" @selected(\App\View\OldInput::text('from_account_id') === (string) $account->id)>{{ $account->name }} · {{ $account->currency }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select name="to_account_id" :label="__('accounts.transferForm.to')" required x-ref="to" x-on:change="sync">
                        <option value="">{{ __('accounts.transferForm.chooseAccount') }}</option>
                        @foreach ($active as $account)
                            <option value="{{ $account->id }}" data-currency="{{ $account->currency }}" @selected(\App\View\OldInput::text('to_account_id') === (string) $account->id)>{{ $account->name }} · {{ $account->currency }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" :label="__('accounts.transferForm.amount')" inputmode="decimal" autocomplete="off" required :placeholder="'0,00'" />
                    <div x-show="exchange">
                        <x-ui.field name="to_amount" :label="__('accounts.transferForm.toAmount')" inputmode="decimal" autocomplete="off" :placeholder="'0,00'" :hint="__('accounts.transferForm.toAmountHint')" x-ref="received" />
                    </div>
                    <x-ui.field name="date" type="date" :label="__('accounts.transferForm.date')" :value="$today" required />
                    <x-ui.field name="description" :label="__('accounts.transferForm.note').' '.__('accounts.transferForm.optional')" maxlength="255" />
                    <x-ui.button class="w-full">{{ __('accounts.transferForm.submit') }}</x-ui.button>
                @endif
            </form>

            <form method="POST" action="{{ $form ? route('accounts.update', $form->id) : route('accounts.store') }}" class="space-y-4" aria-labelledby="hesap-baslik" x-data="accountForm">
                @csrf
                @if ($form)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="hesap-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('accounts.accountForm.editTitle') : __('accounts.accountForm.createTitle') }}</h2>
                <x-ui.field name="name" :label="__('accounts.accountForm.name')" :value="$form?->name" maxlength="60" required :placeholder="__('accounts.accountForm.namePlaceholder')" :autofocus="(bool) $form" />
                <x-ui.select name="type" :label="__('accounts.accountForm.type')" x-ref="type" x-on:change="sync">
                    @foreach ($typeKeys as $type => $key)
                        <option value="{{ $type }}" @selected(old('type', $form?->type ?? 'bank') === $type)>{{ __('accounts.types.'.$key) }}</option>
                    @endforeach
                </x-ui.select>
                @if ($form)
                    <div>
                        <p class="text-sm font-medium text-ink-2">{{ __('accounts.accountForm.currency') }}</p>
                        <p class="mt-1 text-ink">{{ $form->currency }}</p>
                        <p class="mt-1 text-xs text-ink-3">{{ __('accounts.accountForm.currencyLocked') }}</p>
                    </div>
                @else
                    <x-ui.select name="currency" :label="__('accounts.accountForm.currency')">
                        @foreach ($currencies as $code)
                            <option value="{{ $code }}" @selected(old('currency', $defaultCurrency) === $code)>{{ $code }}</option>
                        @endforeach
                    </x-ui.select>
                @endif
                <x-ui.field name="opening_balance" :label="__('accounts.accountForm.openingBalance')" :value="$form ? \App\View\MoneyInput::value($form->opening_balance->minor) : null" inputmode="decimal" autocomplete="off" :placeholder="'0,00'" :hint="__('accounts.accountForm.openingBalanceHint')" />
                <x-ui.field name="card_last_four" :label="__('accounts.accountForm.cardLastFour')" :value="$form?->card_last_four" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" :hint="__('accounts.accountForm.cardLastFourHint')" />
                <fieldset class="space-y-4 border-l-2 border-accent/40 pl-3" x-show="isCard" @unless ($isCard) x-cloak @endunless>
                    <legend class="text-xs font-semibold tracking-wide text-ink-2 uppercase">{{ __('accounts.accountForm.cardTitle') }}</legend>
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.field name="statement_day" type="number" min="1" max="31" :label="__('accounts.accountForm.statementDay')" :value="$form?->statement_day" />
                        <x-ui.field name="payment_due_days" type="number" min="1" max="31" :label="__('accounts.accountForm.paymentDueDays')" :value="$form?->payment_due_days" />
                    </div>
                    <p class="-mt-2 text-xs text-ink-3">{{ __('accounts.accountForm.statementDayHint') }}</p>
                    <x-ui.select name="due_shift" :label="__('accounts.accountForm.dueShift')">
                        @foreach (\App\Domain\Card\DueShift::cases() as $shift)
                            <option value="{{ $shift->value }}" @selected(old('due_shift', $form?->due_shift->value) === $shift->value)>{{ __('accounts.accountForm.dueShiftOptions.'.$shift->value) }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="credit_limit" :label="__('accounts.accountForm.creditLimit')" :value="$form?->credit_limit ? \App\View\MoneyInput::value($form->credit_limit->minor) : null" inputmode="decimal" autocomplete="off" />
                </fieldset>
                <div class="flex gap-2">
                    <x-ui.button class="flex-1">{{ $form ? __('accounts.accountForm.save') : __('accounts.accountForm.create') }}</x-ui.button>
                    @if ($form)
                        <x-ui.button variant="quiet" :href="route('accounts.index')">{{ __('accounts.accountForm.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>
        </aside>
    </div>
</x-layouts.app>

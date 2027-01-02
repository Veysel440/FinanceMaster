{{--
    Düzenli işlemler: tutarı beklenen faturalar, ileriye bakış (bu ay kalan, gelecek ay; para birimi
    başına), kayıtlardan bulunan öneriler, kurallar ve yanda ekleme/düzeltme
    formu. Yeni kural tek kullanımlık belirteçle gönderilir. Düzeltmede takvim
    kilitlidir.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $form = $editing;
    $date = fn ($d, string $f = 'j F Y') => $d->locale($locale)->translatedFormat($f);
    $money = fn (int $m, string $c) => MoneyFormatter::format($m, $c, $locale, $masked);
    $nextMonthName = $today->startOfMonth()->addMonth()->locale($locale)->translatedFormat('F');

    $defaults = [
        'type' => $form->type ?? ($prefill['type'] ?? 'expense'),
        'account_id' => $form->account_id ?? ($prefill['account_id'] ?? $accounts->first()?->id),
        'amount' => $form ? MoneyInput::value($form->amount->minor) : (isset($prefill) && ! $masked ? MoneyInput::value($prefill['amount_minor']) : null),
        'category_id' => $form->category_id ?? ($prefill['category_id'] ?? null),
        'description' => $form ? $form->description : ($prefill['description'] ?? null),
        'frequency' => $prefill['frequency'] ?? 'monthly',
        'start_date' => $prefill['next_date'] ?? $today->toDateString(),
    ];
    $type = old('type', $defaults['type']);
    $accountId = (int) old('account_id', $defaults['account_id']);
    $currencyOf = $accounts->pluck('currency', 'id');
@endphp
<x-layouts.app :title="__('recurring.title')">
    <x-ui.page-header :title="__('recurring.title')" :note="__('recurring.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            @if ($waiting->isEmpty())
                <p id="bekleyenler" class="text-sm text-ink-3">{{ __('recurring.pending.none') }}</p>
            @else
                <x-ui.sheet :title="__('recurring.pending.title')" id="bekleyenler">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('recurring.pending.hint') }}</p>
                    <ul class="divide-y divide-rule">
                        @foreach ($waiting as $item)
                            @php
                                $due = $item->due_on->toDateString();
                                $bag = \App\Http\Requests\Web\PayOccurrenceForm::bag($item->rule->id, $due);
                                $name = $item->rule->description ?: ($item->rule->category->name ?? '—');
                            @endphp
                            <li class="px-4 py-3">
                                <p class="font-medium text-ink">{{ $name }}</p>
                                <p class="text-xs text-ink-3">{{ $date($item->due_on) }} · {{ $item->rule->account->name ?? '—' }} · {{ __('recurring.pending.estimate', ['amount' => $money($item->rule->amount->minor, $item->rule->currency)]) }}</p>
                                <div class="mt-2 flex flex-wrap items-end gap-3">
                                    <form method="POST" action="{{ route('recurring.pay', [$item->rule->id, $due]) }}" class="flex flex-wrap items-start gap-3" aria-label="{{ __('recurring.pending.payItem', ['name' => $name]) }}">
                                        @csrf
                                        <input type="hidden" name="_form" value="{{ $bag }}">
                                        <x-ui.field name="amount" id="tutar-{{ $item->id }}" :bag="$bag" :form="$bag" :label="__('recurring.pending.amount', ['currency' => $item->rule->currency])" inputmode="decimal" autocomplete="off" required :placeholder="__('transactions.form.amountPlaceholder')" />
                                        <x-ui.field name="date" type="date" id="gun-{{ $item->id }}" :bag="$bag" :form="$bag" :label="__('recurring.pending.date')" :value="$due" required />
                                        <x-ui.button class="mt-6">{{ __('recurring.pending.pay') }}</x-ui.button>
                                    </form>
                                    <form method="POST" action="{{ route('recurring.skip', [$item->rule->id, $due]) }}">
                                        @csrf
                                        <x-ui.button variant="link">{{ __('recurring.pending.skip') }}<span class="sr-only">: {{ $name }}</span></x-ui.button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif

            @if ($outlook !== [])
                <section aria-labelledby="ileri-baslik">
                    <h2 id="ileri-baslik" class="sr-only">{{ __('web.recurring.outlookTitle') }}</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @foreach (['thisMonth' => __('web.recurring.thisMonth'), 'nextMonth' => __('web.recurring.nextMonth').' · '.$nextMonthName] as $slot => $label)
                            <div class="rounded-[4px] border border-rule bg-sheet p-4">
                                <p class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ $label }}</p>
                                @foreach ($outlook as $cur => $o)
                                    <dl class="figures mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-0.5 text-sm">
                                        <dt class="text-ink-2">{{ __('web.recurring.outlookOut') }}</dt>
                                        <dd class="text-right font-semibold text-ink">{{ $money($o[$slot]['expense'], $cur) }}</dd>
                                        @if ($o[$slot]['income'] > 0)
                                            <dt class="text-ink-2">{{ __('web.recurring.outlookIn') }}</dt>
                                            <dd class="text-right text-income">{{ $money($o[$slot]['income'], $cur) }}</dd>
                                        @endif
                                    </dl>
                                    <p class="mt-1 text-xs text-ink-3">{{ trans_choice('web.recurring.outlookCount', $o[$slot]['count'], ['count' => $o[$slot]['count']]) }}</p>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @foreach ($outlook as $cur => $o)
                        <p class="figures mt-3 text-sm text-ink-2">
                            {{ __('recurring.list.monthlyLoad', ['amount' => $money($o['monthly']['expense'], $cur)]) }}
                            @if ($o['monthly']['income'] > 0)
                                · {{ __('web.recurring.monthlyIncome', ['amount' => $money($o['monthly']['income'], $cur)]) }}
                            @endif
                        </p>
                    @endforeach
                </section>
            @endif

            @if ($suggestions !== [])
                <x-ui.sheet :title="__('recurring.suggestions.title')" id="oneriler">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('recurring.suggestions.hint') }}</p>
                    <ul class="divide-y divide-rule">
                        @foreach ($suggestions as $s)
                            @php
                                $name = $s['description'] !== '' ? $s['description'] : $s['category'];
                            @endphp
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium text-ink">{{ $name }}</p>
                                    <p class="text-xs text-ink-3">
                                        {{ __('recurring.suggestions.every.'.$s['frequency']) }} · {{ $s['account'] }} ·
                                        {{ __('recurring.suggestions.meta', ['count' => $s['occurrences'], 'date' => $date(\Carbon\CarbonImmutable::parse($s['last_date']), 'j M')]) }}
                                    </p>
                                </div>
                                <span @class(['figures whitespace-nowrap text-sm', 'text-income' => $s['type'] === 'income', 'text-ink' => $s['type'] !== 'income'])>
                                    @if ($s['amount_varies'])<span class="text-xs text-ink-3">{{ __('recurring.suggestions.approx') }}</span>@endif
                                    {{ $money($s['amount_minor'], $s['currency']) }}
                                </span>
                                <span class="flex flex-wrap items-center gap-1">
                                    <form method="POST" action="{{ route('recurring.suggestions.accept', $s['key']) }}">
                                        @csrf
                                        <x-ui.button variant="quiet" title="{{ __('recurring.suggestions.acceptItem', ['name' => $name]) }}">{{ __('recurring.suggestions.accept') }}</x-ui.button>
                                    </form>
                                    <a href="{{ route('recurring.index', ['oneri' => $s['key']]) }}#kural-baslik" class="rounded-[3px] px-2 py-1.5 text-sm text-ink-2 hover:bg-paper-2 hover:text-ink">
                                        {{ __('recurring.suggestions.create') }}<span class="sr-only">: {{ $name }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('recurring.suggestions.dismiss', $s['key']) }}">
                                        @csrf
                                        <button type="submit" title="{{ __('recurring.suggestions.dismissItem', ['name' => $name]) }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <x-icon name="x" :size="15" /><span class="sr-only">{{ __('recurring.suggestions.dismissItem', ['name' => $name]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif

            @if ($rules->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('recurring.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('recurring.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <x-ui.sheet :title="__('recurring.list.title')" id="kurallar">
                    <ul class="divide-y divide-rule">
                        @foreach ($rules as $rule)
                            @php
                                $name = $rule->description ?: ($rule->category->name ?? '—');
                                $finished = $rule->next_run_on === null;
                            @endphp
                            <li @if ($form?->id === $rule->id) aria-current="true" @endif @class(['grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-4 py-3 sm:flex', 'bg-accent/5' => $form?->id === $rule->id, 'text-ink-3' => $rule->isPaused() || $finished])>
                                <div class="row-span-2 min-w-0 flex-1">
                                    <p class="flex flex-wrap items-baseline gap-2">
                                        <span @class(['min-w-0 font-medium break-words', 'text-ink' => ! ($rule->isPaused() || $finished)])>{{ $name }}</span>
                                        @if ($rule->isPaused())<x-ui.tag>{{ __('recurring.list.paused') }}</x-ui.tag>@endif
                                        @if ($finished)<x-ui.tag>{{ __('recurring.list.finished') }}</x-ui.tag>@endif
                                    </p>
                                    <p class="text-xs text-ink-3">
                                        {{ trans_choice('recurring.frequency.'.$rule->frequency, $rule->interval, ['interval' => $rule->interval]) }}
                                        · {{ $rule->account->name ?? '—' }}
                                        @if ($rule->project) · {{ $rule->project->name }}@endif
                                        @unless ($finished || $rule->isPaused())
                                            · {{ __('recurring.list.next', ['date' => $date($rule->next_run_on)]) }}
                                            @if ($rule->cancel_by?->toDateString() >= $today->toDateString()) · {{ __('recurring.list.cancelBy', ['date' => $date($rule->cancel_by)]) }}@endif
                                        @endunless
                                        · {{ trans_choice('recurring.list.count', $rule->occurrence_count, ['count' => $rule->occurrence_count]) }}
                                    </p>
                                </div>
                                <span class="text-right">
                                @if ($rule->amount_varies)<span class="text-xs text-ink-3">{{ __('recurring.suggestions.approx') }}</span>@endif
                                <x-ui.amount :minor="$rule->amount->minor" :currency="$rule->amount->currency->value" :kind="$rule->type" class="text-sm" />
                                </span>
                                <span class="flex gap-0.5 justify-self-end">
                                    <a href="{{ route('recurring.index', ['duzenle' => $rule->id]) }}#kural-baslik" title="{{ __('recurring.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('recurring.list.editItem', ['name' => $name]) }}</span>
                                    </a>
                                    @unless ($finished)
                                        <form method="POST" action="{{ route('recurring.pause', $rule->id) }}">
                                            @csrf
                                            <input type="hidden" name="paused" value="{{ $rule->isPaused() ? 0 : 1 }}">
                                            <button type="submit" title="{{ $rule->isPaused() ? __('recurring.list.resume') : __('recurring.list.pause') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                                <x-icon :name="$rule->isPaused() ? 'play' : 'pause'" :size="15" /><span class="sr-only">{{ $rule->isPaused() ? __('recurring.list.resume') : __('recurring.list.pause') }}: {{ $name }}</span>
                                            </button>
                                        </form>
                                    @endunless
                                    <form method="POST" action="{{ route('recurring.destroy', $rule->id) }}" x-data="confirmSubmit" data-confirm="{{ __('recurring.toast.confirmDelete', ['name' => $name]) }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('recurring.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('recurring.list.deleteItem', ['name' => $name]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif
        </div>

        <aside class="side-column">
            @if ($accounts->isEmpty() && ! $form)
                <x-ui.alert tone="info">
                    {{ __('web.recurring.needAccount') }}
                    <a href="{{ route('accounts.index') }}#hesap-baslik" class="font-medium underline">{{ __('accounts.accountForm.createTitle') }}</a>
                </x-ui.alert>
            @else
                <form method="POST" action="{{ $form ? route('recurring.update', $form->id) : route('recurring.store') }}" class="space-y-4" aria-labelledby="kural-baslik"
                    x-data="transactionForm" data-hint="{{ __('web.transactions.currencyHint') }}">
                    @csrf
                    @if ($form)
                        @method('PUT')
                    @else
                        <x-form-once />
                    @endif
                    <h2 id="kural-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('recurring.form.editTitle') : __('recurring.form.createTitle') }}</h2>
                    @if ($prefill)
                        <p class="text-xs text-accent">{{ __('recurring.suggestions.filled') }}</p>
                    @endif

                    <fieldset>
                        <legend class="text-sm font-medium text-ink-2">{{ __('recurring.form.typeLegend') }}</legend>
                        <div class="mt-1 inline-flex rounded-[3px] border border-rule-strong p-0.5">
                            @foreach (['expense', 'income'] as $option)
                                <label class="cursor-pointer rounded-[2px] px-4 py-1.5 text-sm text-ink-2 has-checked:bg-ink has-checked:text-paper has-focus-visible:outline-2 has-focus-visible:outline-accent">
                                    <input type="radio" name="type" value="{{ $option }}" class="sr-only" @checked($type === $option)>
                                    {{ __('recurring.form.'.$option) }}
                                </label>
                            @endforeach
                        </div>
                        @error('type')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </fieldset>

                    <x-ui.select name="account_id" :label="__('recurring.form.account')" x-ref="account" x-on:change="sync">
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" data-currency="{{ $account->currency }}" @selected($accountId === $account->id)>{{ $account->name }} · {{ $account->currency }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" :label="__('web.transactions.amount')" :value="$defaults['amount']" inputmode="decimal" autocomplete="off" required
                        :placeholder="__('transactions.form.amountPlaceholder')" :hint="__('web.transactions.currencyHint', ['currency' => $currencyOf[$accountId] ?? ''])" />
                    <div>
                        <input type="hidden" name="amount_varies" value="0">
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-2">
                            <input type="checkbox" name="amount_varies" value="1" aria-describedby="degisken-ipucu" class="size-4 accent-[var(--color-accent)]" @checked(\App\View\OldInput::text('amount_varies', ($form->amount_varies ?? ($prefill['amount_varies'] ?? false)) ? '1' : '0') === '1')>
                            {{ __('recurring.form.varies') }}
                        </label>
                        <p id="degisken-ipucu" class="mt-1 text-xs text-ink-3">{{ __('recurring.form.variesHint') }}</p>
                    </div>
                    <x-ui.select name="category_id" :label="__('recurring.form.category')" required>
                        <option value="">{{ __('recurring.form.categoryPlaceholder') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(\App\View\OldInput::text('category_id', $defaults['category_id']) === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </x-ui.select>
                    @include('projects._select', ['selected' => $form?->project_id, 'hint' => __('projects.auto.recurringHint')])
                    <x-ui.field name="description" :label="__('recurring.form.description').' '.__('recurring.form.optional')" :value="$defaults['description']" maxlength="255" :placeholder="__('recurring.form.descriptionPlaceholder')" />

                    @if ($form)
                        <div class="rounded-[3px] bg-paper-2 p-3 text-sm">
                            <p class="font-medium text-ink">{{ trans_choice('recurring.frequency.'.$form->frequency, $form->interval, ['interval' => $form->interval]) }} · {{ __('web.recurring.started', ['date' => $date($form->start_date)]) }}</p>
                            <p class="mt-1 text-xs text-ink-3">{{ __('recurring.form.scheduleLocked') }}</p>
                        </div>
                    @else
                        <div class="grid grid-cols-[5rem_1fr] gap-3">
                            <x-ui.field name="interval" type="number" :label="__('recurring.form.every')" value="1" min="1" max="52" inputmode="numeric" />
                            <x-ui.select name="frequency" :label="__('recurring.form.frequency')">
                                @foreach (\App\Models\RecurringRule::FREQUENCIES as $f)
                                    <option value="{{ $f }}" @selected(old('frequency', $defaults['frequency']) === $f)>{{ __('recurring.unit.'.$f) }}</option>
                                @endforeach
                            </x-ui.select>
                        </div>
                        <x-ui.field name="start_date" type="date" :label="__('recurring.form.start')" :value="$defaults['start_date']" required
                            :min="$today->subYear()->toDateString()" :max="$today->addYears(5)->toDateString()" :hint="__('recurring.form.startHint')" />
                    @endif
                    <x-ui.field name="end_date" type="date" :label="__('recurring.form.end').' '.__('recurring.form.optional')" :value="$form?->end_date?->toDateString()" :hint="__('recurring.form.endHint')" />
                    {{-- Geçmiş iptal günü boş gelir: kaydedince temizlenir. --}}
                    <x-ui.field name="cancel_by" type="date" :label="__('recurring.form.cancelBy').' '.__('recurring.form.optional')" :value="$form?->cancel_by?->toDateString() >= $today->toDateString() ? $form->cancel_by->toDateString() : null"
                        :min="$today->toDateString()" :max="$today->addYears(5)->toDateString()" :hint="__('recurring.form.cancelByHint')" />

                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ $form ? __('recurring.form.save') : __('recurring.form.submit') }}</x-ui.button>
                        @if ($form || $prefill)
                            <x-ui.button variant="link" :href="route('recurring.index')">{{ __('recurring.form.cancel') }}</x-ui.button>
                        @endif
                    </div>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.app>

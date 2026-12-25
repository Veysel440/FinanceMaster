{{--
    SMS ile kayıt. Önizleme yönlendirmesiz aynı yanıtta çizilir; SMS metni
    her satırda gizli alanda taşınır (sunucuda tutulmaz). Doğrulama kodu ya
    da okunamayan SMS'in metni sayfaya geri yazılmaz.
--}}
@use('App\Domain\Money\Money')
@use('App\Http\Controllers\Web\SmsController')
@use('App\Http\Requests\Sms\PreviewSmsRequest')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@use('App\View\PrivateText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $fmt = fn (string $amount, string $currency) => MoneyFormatter::format(Money::parseMinor($amount), $currency, $locale, $masked);
    $selectable = ['ready', 'needs_input'];
    $tone = ['ready' => 'good', 'needs_input' => 'accent', 'duplicate' => 'plain', 'ignored' => 'plain', 'rejected' => 'bad'];
    $accountsById = $accounts->keyBy('id');
    $field = 'mt-1 block w-full rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-sm text-ink';
@endphp
<x-layouts.app :title="__('sms.title')">
    <x-ui.page-header :title="__('sms.title')" :note="__('sms.note')" />

    @error('form')<x-ui.alert class="mb-6">{{ $message }}</x-ui.alert>@enderror

    <x-ui.sheet :title="__('sms.input.title')">
        <form method="POST" action="{{ route('sms.preview') }}" class="space-y-3 p-4" x-data="sharedSms">
            @csrf
            <label for="sms-metin" class="block text-sm font-medium text-ink-2">{{ __('sms.input.label') }}</label>
            <textarea id="sms-metin" name="text" x-ref="text" rows="6" required maxlength="{{ PreviewSmsRequest::MAX_MESSAGES * (\App\Services\Sms\SmsText::MAX_LENGTH + 4) }}"
                placeholder="{{ __('sms.input.placeholder') }}" aria-describedby="sms-metin-ipucu"
                class="block w-full rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-sm text-ink">{{ $items === null ? old('text') : '' }}</textarea>
            <p id="sms-metin-ipucu" class="text-xs text-ink-3">{{ __('sms.input.hint', ['max' => PreviewSmsRequest::MAX_MESSAGES]) }}</p>
            <p class="text-xs text-ink-3">{{ __('sms.input.share') }}</p>
            <p x-cloak x-show="loaded" class="text-sm text-income" role="status">{{ __('sms.input.shared') }}</p>
            @error('text')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
            <x-ui.button type="submit">{{ __('sms.input.preview') }}</x-ui.button>
        </form>
    </x-ui.sheet>

    @if ($items !== null)
        <section id="okunanlar" aria-labelledby="okunanlar-baslik" class="mt-8">
            <h2 id="okunanlar-baslik" class="font-serif text-xl font-semibold text-ink">{{ __('sms.items.title') }}</h2>
            @if ($skipped > 0)
                <p class="mt-2 text-sm text-danger">{{ __('sms.input.tooMany', ['count' => $skipped + PreviewSmsRequest::MAX_MESSAGES, 'max' => PreviewSmsRequest::MAX_MESSAGES]) }}</p>
            @endif

            <form method="POST" action="{{ route('sms.commit') }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="as_of" value="{{ $as_of }}">
                @foreach ($items as $item)
                    @php
                        $i = $item['index'];
                        $p = $picks[$i] ?? null;
                        $can = in_array($item['status'], $selectable, true);
                        $reverse = ($item['action'] ?? null) === 'reverse';
                        $val = fn (string $key, $default) => $p === null ? $default : ($p[$key] ?? '');
                        $include = $p === null ? ($item['status'] === 'ready' && ! $item['possible_duplicate']) : filter_var($p['include'] ?? false, FILTER_VALIDATE_BOOLEAN);
                        $err = fn (string $f) => $errors->first('sms.'.$i.'.'.$f);
                        $low = $item['confidence'] !== null && min($item['confidence']) < 0.6;
                    @endphp
                    <article class="rounded-[4px] border border-rule bg-sheet p-4" aria-labelledby="sms-{{ $i }}-baslik">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="sms-{{ $i }}-baslik" class="text-sm font-semibold text-ink">#{{ $i + 1 }} · {{ __('sms.items.class.'.($item['class'] ?? 'unknown')) }}</h3>
                            <x-ui.tag :tone="$tone[$item['status']]">{{ __('sms.items.status.'.$item['status']) }}</x-ui.tag>
                            @if ($item['from_pattern'])<span class="text-xs text-ink-3">{{ __('sms.items.fromPattern') }}</span>@endif
                        </div>

                        @if ($item['status'] !== 'rejected')
                            <p class="mt-2 line-clamp-3 text-xs break-words text-ink-3">{{ PrivateText::format($messages[$i], $masked) }}</p>
                            {{-- Metin yalnızca okunabilen SMS için taşınır; OTP ve okunamayan SMS forma girmez. --}}
                            <input type="hidden" name="sms[{{ $i }}][message]" value="{{ $masked ? SmsController::seal($messages[$i]) : $messages[$i] }}">
                        @endif

                        @if (! $can)
                            @if ($item['reason'])
                                <p class="mt-2 text-sm text-ink-2">{{ __('sms.items.reason.'.$item['reason']) }}</p>
                                @if ($item['reason'] === 'reversal_installment')
                                    <a href="{{ route('cards.index') }}" class="mt-1 inline-block text-sm text-accent underline">{{ __('sms.items.openPlans') }}</a>
                                @endif
                            @endif
                        @else
                            @if ($rec = $item['recurring'])
                                <input type="hidden" name="sms[{{ $i }}][include]" value="1">
                                <input type="hidden" name="sms[{{ $i }}][transaction_id]" value="{{ $rec['transaction_id'] }}">
                                <fieldset class="mt-3">
                                    <legend class="text-sm font-medium text-ink">{{ __('sms.items.recurring.found', ['description' => $rec['description'] ?? __('import.rows.noDescription'), 'date' => \Carbon\CarbonImmutable::parse($rec['date'])->locale($locale)->translatedFormat('j M Y'), 'recorded' => $fmt($rec['amount'], $item['currency']), 'bank' => $fmt($item['amount'], $item['currency'])]) }}</legend>
                                    @foreach (['correct', 'record', 'skip'] as $choice)
                                        <label class="mt-1 flex items-center gap-2 text-sm text-ink">
                                            <input type="radio" name="sms[{{ $i }}][action]" value="{{ $choice }}" required class="accent-[var(--color-accent)]" @checked($val('action', '') === $choice)>
                                            {{ __('sms.items.recurring.'.$choice) }}
                                        </label>
                                    @endforeach
                                    @if ($m = $err('action') ?: $err('transaction_id'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                </fieldset>
                            @else
                                <input type="hidden" name="sms[{{ $i }}][action]" value="{{ $item['action'] ?? 'record' }}">
                                <label class="mt-3 flex items-center gap-2 text-sm font-medium text-ink">
                                    <input type="hidden" name="sms[{{ $i }}][include]" value="0">
                                    <input type="checkbox" name="sms[{{ $i }}][include]" value="1" class="size-4 accent-[var(--color-accent)]" @checked($include)>
                                    {{ __('sms.items.include') }}
                                </label>
                            @endif

                            @if ($exp = $item['expected'])
                                <input type="hidden" name="sms[{{ $i }}][recurring_rule_id]" value="{{ $exp['rule_id'] }}">
                                <input type="hidden" name="sms[{{ $i }}][recurring_occurrence_on]" value="{{ $exp['date'] }}">
                                <label class="mt-2 flex items-center gap-2 text-sm text-accent">
                                    <input type="hidden" name="sms[{{ $i }}][link]" value="0">
                                    <input type="checkbox" name="sms[{{ $i }}][link]" value="1" class="size-4 accent-[var(--color-accent)]" @checked($val('link', '1') === '1')>
                                    {{ __('web.recurring.settles', ['name' => $exp['description'] ?? __('import.rows.noDescription'), 'date' => \Carbon\CarbonImmutable::parse($exp['date'])->locale($locale)->translatedFormat('j M')]) }}
                                </label>
                                @if ($m = $err('recurring_rule_id'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                            @endif

                            @if ($item['possible_duplicate'] && ! $item['recurring'])<p class="mt-2 text-sm text-accent">{{ __('sms.items.possibleDuplicate') }}</p>@endif
                            @if ($low)<p class="mt-1 text-xs text-accent">{{ __('sms.items.lowConfidence') }}</p>@endif
                            @if ($item['missing'] !== [])
                                <p class="mt-1 text-xs text-accent">{{ __('sms.items.missing', ['fields' => collect($item['missing'])->map(fn ($f) => __('sms.items.fields.'.$f))->join(', ')]) }}</p>
                            @endif

                            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @if ($reverse)
                                    @if ($item['reversal_of'])
                                        <p class="text-sm text-ink-2 sm:col-span-2 lg:col-span-3">{{ __('sms.items.reversal', ['date' => $item['reversal_of']['date'], 'description' => $item['reversal_of']['description'] ?? '', 'amount' => $fmt($item['reversal_of']['amount'], $accountsById[$item['account_id']]->currency ?? 'TRY')]) }}</p>
                                        <input type="hidden" name="sms[{{ $i }}][reversal_of]" value="{{ $item['reversal_of']['transaction_id'] }}">
                                    @endif
                                @else
                                    <div>
                                        <label for="sms-{{ $i }}-tur" class="block text-xs font-medium text-ink-2">{{ __('sms.items.type') }}</label>
                                        <select id="sms-{{ $i }}-tur" name="sms[{{ $i }}][type]" class="{{ $field }}">
                                            <option value="">{{ __('sms.items.chooseType') }}</option>
                                            <option value="expense" @selected($val('type', $item['type']) === 'expense')>{{ __('sms.items.expense') }}</option>
                                            <option value="income" @selected($val('type', $item['type']) === 'income')>{{ __('sms.items.income') }}</option>
                                        </select>
                                        @if ($m = $err('type'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                    </div>
                                    <fieldset>
                                        <legend class="text-xs font-medium text-ink-2">{{ __('sms.items.amount') }}</legend>
                                        @foreach ($item['amounts'] as $a)
                                            <label class="mt-1 flex items-center gap-2 text-sm text-ink">
                                                <input type="radio" name="sms[{{ $i }}][amount_index]" value="{{ $a['index'] }}" class="accent-[var(--color-accent)]" @checked((string) $val('amount_index', $item['amount_index']) === (string) $a['index'])>
                                                <span class="figures">{{ $fmt($a['amount'], $a['currency']) }}</span>
                                                @if ($a['excluded'])<span class="text-xs text-ink-3">({{ __('sms.items.excluded') }})</span>@endif
                                            </label>
                                        @endforeach
                                        <label for="sms-{{ $i }}-tutar" class="mt-2 block text-xs text-ink-3">{{ __('sms.items.amountManual') }}</label>
                                        <input id="sms-{{ $i }}-tutar" name="sms[{{ $i }}][amount]" inputmode="decimal" autocomplete="off" value="{{ $val('amount', '') }}" class="{{ $field }}">
                                        @if (in_array('currency', $item['missing'], true) && $item['account_id'] && isset($accountsById[$item['account_id']]))
                                            <p class="mt-1 text-xs text-accent">{{ __('sms.items.currencyMismatch', ['currency' => $item['currency'], 'account' => $accountsById[$item['account_id']]->currency]) }}</p>
                                        @endif
                                        @if ($m = $err('amount') ?: $err('amount_index'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                    </fieldset>
                                @endif

                                <div>
                                    <label for="sms-{{ $i }}-hesap" class="block text-xs font-medium text-ink-2">{{ __('sms.items.account') }}</label>
                                    <select id="sms-{{ $i }}-hesap" name="sms[{{ $i }}][account_id]" class="{{ $field }}">
                                        <option value="">{{ __('sms.items.chooseAccount') }}</option>
                                        @foreach ($accounts as $acc)
                                            <option value="{{ $acc->id }}" @selected((string) $val('account_id', $item['account_id']) === (string) $acc->id)>{{ $acc->name }} ({{ $acc->currency }})</option>
                                        @endforeach
                                    </select>
                                    @if ($item['account_match'])
                                        <p class="mt-1 text-xs text-ink-3">{{ __('sms.items.accountMatch.'.$item['account_match'], ['last4' => $item['card_last_four']]) }}</p>
                                    @endif
                                    @if ($m = $err('account_id'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                </div>

                                @unless ($reverse)
                                    <div>
                                        <label for="sms-{{ $i }}-kategori" class="block text-xs font-medium text-ink-2">{{ __('sms.items.category') }}</label>
                                        <select id="sms-{{ $i }}-kategori" name="sms[{{ $i }}][category_id]" class="{{ $field }}">
                                            <option value="">{{ __('sms.items.chooseCategory') }}</option>
                                            @foreach ($categories as $c)
                                                <option value="{{ $c->id }}" @selected((string) $val('category_id', $item['category_id']) === (string) $c->id)>{{ $c->name }}</option>
                                            @endforeach
                                        </select>
                                        @if ($item['category_source'])<p class="mt-1 text-xs text-ink-3">{{ __('sms.items.categorySource.'.$item['category_source']) }}</p>@endif
                                        @if ($m = $err('category_id'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                    </div>
                                @endunless

                                <div>
                                    <label for="sms-{{ $i }}-tarih" class="block text-xs font-medium text-ink-2">{{ __('sms.items.date') }}</label>
                                    <input id="sms-{{ $i }}-tarih" type="date" name="sms[{{ $i }}][date]" value="{{ $val('date', $item['date']) }}" class="{{ $field }}">
                                    @if ($item['date_guessed'])<p class="mt-1 text-xs text-accent">{{ __('sms.items.dateGuessed') }}</p>@endif
                                    @if ($m = $err('date'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                </div>

                                @if (! $reverse && $item['action'] !== 'installment' && $projects->isNotEmpty())
                                    <div>
                                        <label for="sms-{{ $i }}-proje" class="block text-xs font-medium text-ink-2">{{ __('projects.transaction.label') }}</label>
                                        <select id="sms-{{ $i }}-proje" name="sms[{{ $i }}][project_id]" class="{{ $field }}">
                                            <option value="">{{ __('projects.transaction.none') }}</option>
                                            @foreach ($projects as $p)
                                                <option value="{{ $p->id }}" @selected((string) $val('project_id', $item['project_id']) === (string) $p->id)>{{ $p->name }}@if ($p->isFinished()) ({{ __('projects.finished') }})@endif</option>
                                            @endforeach
                                        </select>
                                        @if ($m = $err('project_id'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                    </div>
                                @endif

                                @unless ($reverse)
                                    @if (count($item['merchants']) > 1)
                                        <div>
                                            <label for="sms-{{ $i }}-isyeri" class="block text-xs font-medium text-ink-2">{{ __('sms.items.merchant') }}</label>
                                            <select id="sms-{{ $i }}-isyeri" name="sms[{{ $i }}][merchant_group]" class="{{ $field }}">
                                                @foreach ($item['merchants'] as $mc)
                                                    <option value="{{ $mc['index'] }}" @selected((string) $val('merchant_group', $item['merchant_group']) === (string) $mc['index'])>{{ $mc['text'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                    <div class="sm:col-span-2 lg:col-span-1">
                                        <label for="sms-{{ $i }}-aciklama" class="block text-xs font-medium text-ink-2">{{ __('sms.items.description') }}</label>
                                        <input id="sms-{{ $i }}-aciklama" name="sms[{{ $i }}][description]" maxlength="255" value="{{ $val('description', $item['description'] ?? '') }}" class="{{ $field }}">
                                        @if ($item['original_description'])<p class="mt-1 text-xs text-ink-3">{{ $item['original_description'] }}</p>@endif
                                        @if ($m = $err('description'))<p class="mt-1 text-xs text-danger">{{ $m }}</p>@endif
                                    </div>
                                    @if ($item['installment_count'])
                                        <p class="text-sm text-ink-2 sm:col-span-2 lg:col-span-3">{{ __('sms.items.installments', ['count' => $item['installment_count']]) }}</p>
                                    @endif
                                @endunless
                            </div>
                            @if ($m = $err('as_of') ?: $err('message'))<p class="mt-2 text-xs text-danger">{{ $m }}</p>@endif
                        @endif
                    </article>
                @endforeach

                @if (collect($items)->contains(fn ($it) => in_array($it['status'], $selectable, true)))
                    <x-ui.button type="submit">{{ __('sms.summary.save') }}</x-ui.button>
                @endif
            </form>
        </section>
    @endif

    <x-ui.sheet :title="__('sms.patterns.title')" id="bicimler" class="mt-10">
        <p class="px-4 pt-3 text-xs text-ink-3">{{ __('sms.patterns.note') }}</p>
        @if ($patterns->isEmpty())
            <p class="p-4 text-sm text-ink-3">{{ __('sms.patterns.empty') }}</p>
        @else
            <ul class="divide-y divide-rule">
                @foreach ($patterns as $pt)
                    <li class="flex items-center gap-3 px-4 py-2 text-sm">
                        <span class="min-w-0 flex-1 text-ink">{{ __('sms.items.class.'.$pt->class) }}</span>
                        <span class="text-xs text-ink-3">{{ trans_choice('sms.patterns.uses', (int) $pt->uses, ['count' => (int) $pt->uses]) }}</span>
                        <form method="POST" action="{{ route('sms.patterns.destroy', $pt->id) }}" x-data="confirmSubmit" data-confirm="{{ __('sms.patterns.confirmDelete') }}" x-on:submit="check">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="danger">{{ __('sms.patterns.delete') }}</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.sheet>
</x-layouts.app>

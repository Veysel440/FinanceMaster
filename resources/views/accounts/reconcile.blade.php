{{--
    Mutabakat (ADR 0037): bankadaki bakiye, karşılaştırma, farkı açıklayan
    olasılıklar, hareket listesi ve düzeltme. JavaScript olmadan da çalışır:
    işaretler formla gönderilir, sunucu hesaplar; Alpine kalan farkı canlı
    gösterir. Gizlilik modunda tutar içeren bölüm çizilmez.
--}}
@use('App\Http\Requests\Web\StartReconciliationForm')
@use('App\Services\Reconciliation\Reconciliations')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $cur = $account->currency;
    $card = $account->isCreditCard();
    $money = fn (int $m) => MoneyFormatter::format($m, $cur, $locale, $masked);
    $signed = fn (int $m) => ($m > 0 ? '+' : '').$money($m);
    $date = fn ($d, string $fmt = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $suffix = $card ? 'Card' : ($account->type === 'cash' ? 'Cash' : '');
    $bank = $open?->bank_balance_minor;
    $gap = $open === null ? 0 : $book - $bank;
    $checked = (array) old('pending', []);
    // Nakitte beklemede hareket olmaz: para ya cüzdandadır ya değildir.
    $cash = $account->type === 'cash';
    // Transfer düzenlenmez; hesaplar sayfasından silinip yeniden yazılır.
    $editUrl = fn ($m) => $m->isTransfer() ? route('accounts.index').'#transferler' : route('transactions.edit', [$m->id(), 'mutabakat' => $account->id]);
    $link = 'text-ink underline decoration-rule-strong underline-offset-2 hover:decoration-ink';
    $shownFirst = 50;
@endphp
<x-layouts.app :title="__('reconcile.title').' · '.$account->name">
    <p class="mb-2 text-sm"><a href="{{ route('accounts.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('reconcile.back') }}</a></p>
    <x-ui.page-header :title="__('reconcile.heading', ['name' => $account->name])" :note="__('reconcile.note'.($cash ? 'Cash' : ''))" />

    @foreach (['form', 'action', 'pending', 'gap'] as $field)
        @error($field)
            <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
        @enderror
    @endforeach

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($drift !== 0)
                <section role="status" class="rounded-[4px] border border-danger/40 bg-danger-wash p-4 text-sm text-ink">
                    <h2 class="font-serif text-lg font-semibold">{{ __('reconcile.drift.title') }}</h2>
                    <p class="figures mt-1">{{ __('reconcile.drift.body', ['date' => $date($last->statement_on), 'amount' => $signed($drift)]) }}</p>
                    @if ($changed !== [])
                        <p class="mt-3 font-medium">{{ __('reconcile.drift.changed') }}</p>
                        <ul class="mt-1 space-y-1">
                            @foreach ($changed as $c)
                                <li class="break-words">
                                    @if ($c['action'] === 'transaction_updated')
                                        <a href="{{ route('transactions.edit', [$c['id'], 'mutabakat' => $account->id]) }}" class="{{ $link }}">{{ $c['name'] ?: __('reconcile.drift.unnamed') }}</a>
                                    @elseif ($c['type'] !== 'account')
                                        {{ $c['name'] ?: __('reconcile.drift.unnamed') }}
                                    @endif
                                    <span class="text-ink-2">{{ __('reconcile.drift.'.$c['action']) }} · {{ $date($c['at'], 'j M') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="mt-3 text-ink-2">{{ __('reconcile.drift.hint') }}</p>
                </section>
            @elseif ($open === null)
                <div class="text-ink">
                    <p>{{ $last ? __('reconcile.last.ok', ['date' => $date($last->statement_on)]) : __('reconcile.last.never') }}</p>
                    @if ($waiting !== [])
                        <p class="mt-1 text-sm text-ink-2">{{ trans_choice('reconcile.last.waiting', count($waiting), ['count' => count($waiting)]) }}</p>
                        <ul class="figures mt-2 divide-y divide-rule border-y border-rule text-sm">
                            @foreach ($waiting as $m)
                                <li class="flex items-baseline justify-between gap-3 py-2">
                                    <span class="min-w-0 break-words">{{ $m->name }} <span class="text-xs text-ink-3">{{ $date($m->date, 'j M') }}</span></span>
                                    <span class="shrink-0">{{ $signed($m->minor) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            @if ($open !== null && $masked)
                <x-ui.alert tone="info">{{ __('reconcile.compare.masked') }}</x-ui.alert>
            @elseif ($open !== null)
                <form method="POST" action="{{ route('accounts.reconcile.complete', $account->id) }}" class="space-y-8"
                    x-data="reconcileForm" x-on:change="update" data-gap="{{ $gap }}" data-book="{{ $book }}" data-currency="{{ $cur }}" data-locale="{{ $locale }}">
                    @csrf
                    <input type="hidden" name="gap" value="{{ $gap }}">
                    <section aria-labelledby="karsilastirma-baslik" class="rounded-[4px] border border-rule bg-sheet p-4">
                        <h2 id="karsilastirma-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('reconcile.compare.title', ['date' => $date($open->statement_on)]) }}</h2>
                        <dl class="figures mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3 sm:gap-4">
                            @foreach (['bank' => $bank, 'book' => $book] as $side => $minor)
                                <div class="flex items-baseline justify-between gap-3 sm:block">
                                    <dt class="text-sm text-ink-2">{{ __('reconcile.compare.'.$side.($cash && $side === 'bank' ? 'Cash' : '')) }}</dt>
                                    <dd class="font-serif text-xl font-semibold text-ink">{{ $money($minor) }}</dd>
                                </div>
                            @endforeach
                            <div class="flex items-baseline justify-between gap-3 border-t border-rule pt-2 sm:block sm:border-0 sm:pt-0">
                                <dt class="text-sm text-ink-2">{{ __('reconcile.compare.gap') }}</dt>
                                <dd class="font-serif text-xl font-semibold text-ink" aria-live="polite" x-ref="gap">{{ $signed($gap) }}</dd>
                            </div>
                        </dl>
                        {{-- İşaretlenenler farkı kapatınca üç tutar birbirini tutmuyor görünmesin. --}}
                        @if (! $cash)
                            <p class="figures mt-3 text-sm text-ink-2" aria-live="polite" x-ref="excluded" data-text="{{ __('reconcile.compare.excluded') }}"></p>
                        @endif
                        <p class="figures mt-3 text-sm text-ink-2" x-show="isUntouched" @if ($gap === 0) x-cloak @endif>{{ $gap === 0 ? '' : __('reconcile.compare.'.($gap > 0 ? 'over' : 'under').($cash ? 'Cash' : '')) }}</p>
                        <p class="mt-3 text-sm font-medium text-income" x-show="isMatched" @if ($gap !== 0) x-cloak @endif>{{ __('reconcile.compare.matched') }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <x-ui.button name="action" value="match" x-show="isMatched" :x-cloak="$gap !== 0">{{ __('reconcile.compare.finish') }}</x-ui.button>
                            @if ($gap !== 0)
                                @if (! $cash)
                                    <noscript><x-ui.button name="action" value="match">{{ __('reconcile.compare.finish') }}</x-ui.button></noscript>
                                @endif
                                <x-ui.button :href="route('transactions.create', ['hesap' => $account->id, 'tur' => $gap > 0 ? 'expense' : 'income', 'mutabakat' => $account->id])" x-show="isOpen">
                                    <x-icon name="plus" :size="15" />{{ __('reconcile.missing.'.($gap > 0 ? 'expense' : 'income')) }}
                                </x-ui.button>
                            @endif
                        </div>
                    </section>

                    @if ($gap !== 0)
                        <x-ui.sheet :title="__('reconcile.suggest.title')" id="oneriler">
                            @if ($suggestions === [])
                                <p class="p-4 text-sm text-ink-2">{{ __('reconcile.suggest.none') }}</p>
                            @else
                                <ul class="divide-y divide-rule">
                                    @foreach ($suggestions as $s)
                                        @php
                                            $first = $s->movements[0];
                                            $text = match ($s->kind) {
                                                'later' => __('reconcile.suggest.later', ['date' => $date($s->detail)]),
                                                'sign' => __('reconcile.suggest.'.($first->isTransfer() ? 'signTransfer' : ($first->minor > 0 ? 'signIncome' : 'signExpense'))),
                                                'digits' => __('reconcile.suggest.digits', ['wrong' => $money(abs($first->minor)), 'right' => $money((int) $s->detail)]),
                                                'pending' => trans_choice('reconcile.suggest.pending', count($s->movements)),
                                                default => __('reconcile.suggest.'.$s->kind),
                                            };
                                            $shown = array_slice($s->movements, 0, 5);
                                            $more = count($s->movements) - count($shown);
                                        @endphp
                                        <li class="px-4 py-3">
                                            <p class="figures text-sm text-ink">{{ $text }}</p>
                                            <ul class="figures mt-1.5 space-y-1 text-sm">
                                                @foreach ($shown as $m)
                                                    <li class="flex items-baseline justify-between gap-3">
                                                        <span class="min-w-0"><a href="{{ $editUrl($m) }}" class="break-words {{ $link }}">{{ $m->name }}</a> <span class="text-xs whitespace-nowrap text-ink-3">{{ $date($m->date, 'j M') }}</span></span>
                                                        <span class="shrink-0 text-ink-2">{{ $signed($m->minor) }}</span>
                                                    </li>
                                                @endforeach
                                                @if ($more > 0)
                                                    <li class="text-xs text-ink-3">{{ trans_choice('reconcile.suggest.more', $more, ['count' => $more]) }}</li>
                                                @endif
                                            </ul>
                                            @if ($s->isPending())
                                                <button type="button" x-cloak x-show="isReady" x-on:click="apply" data-keys="{{ implode(' ', array_map(fn ($m) => $m->key, $s->movements)) }}"
                                                    class="mt-2 rounded-[3px] border border-rule-strong px-3 py-1.5 text-sm text-ink transition-colors hover:border-ink-3 hover:bg-paper-2">{{ __('reconcile.suggest.apply') }}</button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </x-ui.sheet>
                    @endif

                    <x-ui.sheet :title="__('reconcile.list.'.($drift !== 0 ? 'titleAll' : 'title'))" id="hareketler">
                        @if ($movements === [])
                            <p class="p-4 text-sm text-ink-2">{{ __('reconcile.list.empty') }}</p>
                        @else
                            <p class="px-4 pt-3 text-xs text-ink-3 empty:hidden">{{ $cash ? '' : __('reconcile.list.note') }}@if (count($movements) >= Reconciliations::MAX_MOVEMENTS) {{ __('reconcile.list.limited', ['count' => Reconciliations::MAX_MOVEMENTS]) }}@endif</p>
                            @foreach (array_filter([array_slice($movements, 0, $shownFirst), array_slice($movements, $shownFirst)]) as $part)
                                @if (! $loop->first)
                                    <details class="border-t border-rule">
                                        <summary class="cursor-pointer px-4 py-3 text-sm text-ink-2 hover:text-ink">{{ trans_choice('reconcile.list.older', count($part), ['count' => count($part)]) }}</summary>
                                @endif
                                <ul class="divide-y divide-rule">
                                    @foreach ($part as $m)
                                        <li class="flex items-center gap-3 px-4 py-2.5">
                                            <div class="min-w-0 flex-1">
                                                <a href="{{ $editUrl($m) }}" class="block break-words text-ink hover:text-accent">{{ $m->name }}</a>
                                                <time datetime="{{ $m->date }}" class="text-xs text-ink-3">{{ $date($m->date, 'j M Y') }}</time>
                                            </div>
                                            <div class="shrink-0 text-right">
                                                <p class="figures text-ink">{{ $signed($m->minor) }}</p>
                                                @if (! $cash)
                                                <label class="-my-1 inline-flex cursor-pointer items-center gap-1.5 py-1 text-xs text-ink-2 has-checked:font-medium has-checked:text-ink">
                                                    <input type="checkbox" name="pending[]" value="{{ $m->key }}" data-minor="{{ $m->minor }}" class="size-4 accent-accent" @checked(in_array($m->key, $checked, true))>
                                                    <span aria-hidden="true">{{ __('reconcile.list.notAtBank') }}</span><span class="sr-only">{{ __('reconcile.list.notAtBankSr', ['name' => $m->name, 'date' => $date($m->date)]) }}</span>
                                                </label>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                @if (! $loop->first)
                                    </details>
                                @endif
                            @endforeach
                        @endif
                    </x-ui.sheet>

                    @if ($gap !== 0)
                        <details class="text-sm">
                            <summary class="cursor-pointer font-medium text-ink-2 hover:text-ink">{{ __('reconcile.adjust.title') }}</summary>
                            <p class="mt-2 max-w-[60ch] text-ink-2">{{ __('reconcile.adjust.body') }}</p>
                            <div class="mt-3 space-y-4">
                                @foreach ($last === null ? ['opening', 'record'] : ['record'] as $fix)
                                    <div>
                                        <x-ui.button variant="quiet" name="action" :value="$fix" data-confirm="{{ __('reconcile.adjust.confirm') }}" x-on:click="confirmFix">{{ __('reconcile.adjust.'.$fix) }}</x-ui.button>
                                        <p class="mt-1 text-xs text-ink-3">{{ __('reconcile.adjust.'.$fix.'Hint') }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </form>
            @endif

            @if ($history->isNotEmpty())
                <section aria-labelledby="gecmis-baslik">
                    <h2 id="gecmis-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('reconcile.history.title') }}</h2>
                    <ul class="figures mt-2 divide-y divide-rule border-y border-rule text-sm">
                        @foreach ($history as $h)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-3 py-2">
                                <span class="text-ink-2">{{ $date($h->statement_on) }}</span>
                                <span class="text-right text-ink">{{ $money($h->bank_balance_minor) }}
                                    @if ($h->adjustment_minor !== 0)
                                        <span class="block text-xs text-ink-3">{{ __('reconcile.history.adjusted', ['amount' => $signed($h->adjustment_minor)]) }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <form method="POST" action="{{ route('accounts.reconcile.destroy', [$account->id, $last->id]) }}" class="mt-2" x-data="confirmSubmit" data-confirm="{{ __('reconcile.history.confirmUndo') }}" x-on:submit="check">
                        @csrf
                        @method('DELETE')
                        <x-ui.button variant="link"><x-icon name="undo-2" :size="14" />{{ __('reconcile.history.undo') }}</x-ui.button>
                    </form>
                </section>
            @endif
        </div>

        <aside @class(['side-column space-y-8', 'order-first xl:order-none' => $open === null])>
            <form method="POST" action="{{ route('accounts.reconcile.start', $account->id) }}" class="space-y-4" aria-labelledby="bakiye-baslik">
                @csrf
                <h2 id="bakiye-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $open === null ? __('reconcile.form.title') : __('reconcile.form.change') }}</h2>
                <x-ui.field name="amount" :label="__('reconcile.form.amount'.$suffix).' ('.$cur.')'" :value="$bank === null || $masked ? null : MoneyInput::value(abs($bank))" inputmode="decimal" autocomplete="off" required placeholder="0,00" :hint="__('reconcile.form.hint'.$suffix)" />
                @if (! $cash)
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-ink-2">
                        <input type="hidden" name="opposite" value="0">
                        <input type="checkbox" name="opposite" value="1" class="size-4 accent-accent" @checked(old('opposite', $bank !== null && $bank !== 0 && ($bank < 0) !== $card ? '1' : '0') === '1')>
                        {{ __('reconcile.form.opposite'.($card ? 'Card' : '')) }}
                    </label>
                @endif
                <x-ui.field name="statement_on" type="date" :label="__('reconcile.form.date')" :value="($open->statement_on ?? $today)->toDateString()" required
                    :min="$last?->statement_on->toDateString() ?? StartReconciliationForm::EARLIEST" :max="$today->toDateString()" />
                <x-ui.button :variant="$open === null ? 'primary' : 'quiet'">{{ $open === null ? __('reconcile.form.submit') : __('reconcile.form.update') }}</x-ui.button>
            </form>

            @if ($open !== null)
                <form method="POST" action="{{ route('accounts.reconcile.destroy', [$account->id, $open->id]) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.button variant="link">{{ __('reconcile.compare.cancel') }}</x-ui.button>
                </form>
            @endif

            <section aria-labelledby="yontem-baslik" @class(['text-sm', 'hidden xl:block' => $open === null])>
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('reconcile.method.title') }}</h2>
                @foreach (['book', 'suggest', 'watch'] as $note)
                    <p class="mt-2 text-ink-2">{{ __('reconcile.method.'.$note) }}</p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

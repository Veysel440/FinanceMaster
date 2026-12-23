{{--
    Hedef sayfası: ilerleme ve tahmin, katkı formu ve geçmişi, otomatik birikim
    planı ve aylık çalışmaları. Katkı formu tek kullanımlık belirteçle
    gönderilir. Arşivdeki hedefte yazma formları gösterilmez.
--}}
@use('App\Models\GoalAutosave')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@use('App\View\RichText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $cur = $goal->currency;
    $money = fn (int $m) => MoneyFormatter::format(abs($m), $cur, $locale, $masked);
    $saved = $goal->current_amount->minor;
    $target = $goal->target_amount->minor;
    $pct = $target > 0 ? min(100, intdiv($saved * 100, $target)) : 0;
    $done = $goal->remaining()->isZero();
    $archived = $goal->archived_at !== null;
    $plan = $goal->autosave;
    $percentText = function (?int $bp) use ($locale): string {
        if ($bp === null) {
            return '';
        }
        $sep = $locale === 'tr' ? ',' : '.';

        return intdiv($bp, 100).($bp % 100 === 0 ? '' : $sep.rtrim(str_pad((string) ($bp % 100), 2, '0', STR_PAD_LEFT), '0'));
    };
    $autoOld = old('_form') === 'otomatik';
    $katkiOld = old('_form') === 'katki';
    $mode = $autoOld ? old('mode', GoalAutosave::FIXED) : ($plan->mode ?? GoalAutosave::FIXED);
    $rich = ['b' => fn ($i) => '<strong class="font-semibold text-ink">'.$i.'</strong>'];
@endphp
<x-layouts.app :title="$goal->title">
    <p class="mb-2 text-sm"><a href="{{ route('goals.index') }}" class="inline-flex items-center gap-1 text-ink-2 hover:text-ink"><x-icon name="chevron-left" :size="15" />{{ __('web.goals.back') }}</a></p>
    <x-ui.page-header :title="$goal->title" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror
    @if ($archived)
        <div class="mb-6 space-y-2">
            <x-ui.alert tone="info">{{ __('web.goals.archivedNote') }}</x-ui.alert>
            <form method="POST" action="{{ route('goals.restore', $goal->id) }}">
                @csrf
                <x-ui.button variant="quiet"><x-icon name="archive-restore" :size="15" />{{ __('goals.archived.restore') }}</x-ui.button>
            </form>
        </div>
    @endif

    <section class="mb-8" aria-label="{{ __('goals.list.progressLabel', ['name' => $goal->title]) }}">
        <p class="figures font-serif text-4xl font-semibold text-ink">{{ $money($saved) }} <span class="text-xl font-normal text-ink-3">/ {{ $money($target) }}</span></p>
        <div class="mt-3 h-3 max-w-2xl rounded-full bg-paper-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ __('goals.list.progressLabel', ['name' => $goal->title]) }}">
            <span @class(['block h-full rounded-full', 'bg-income' => $done, 'bg-accent' => ! $done]) style="width: {{ $pct }}%"></span>
        </div>
        <p class="mt-3 max-w-2xl text-ink-2">
            @if ($done)
                {{ __('goals.list.reached', ['date' => $goal->end_date->locale($locale)->translatedFormat('j F Y')]) }}
            @else
                {{ RichText::render(__('goals.list.remaining', ['left' => $money($goal->remaining()->minor), 'date' => $goal->end_date->locale($locale)->translatedFormat('j F Y'), 'monthly' => $money($goal->monthlyNeeded()->minor)]), $rich + ['ink' => fn ($i) => '<span class="figures font-medium text-ink">'.$i.'</span>']) }}
                @unless ($masked)
                    <span class="mt-1 block text-sm text-ink-3">@include('goals.partials.forecast', ['f' => $forecast])</span>
                @endunless
            @endif
        </p>
    </section>

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            <x-ui.sheet :title="__('web.goals.contributionsTitle')" id="katkilar">
                @if ($contributions->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('goals.contribution.empty') }}</p>
                @else
                    <ul class="divide-y divide-rule">
                        @foreach ($contributions as $c)
                            @php
                                $runId = $runByContribution[$c->id] ?? null;
                            @endphp
                            <li class="flex items-baseline gap-3 px-4 py-2.5">
                                <time datetime="{{ $c->date->toDateString() }}" class="figures w-20 shrink-0 text-xs text-ink-3">{{ $c->date->locale($locale)->translatedFormat('j M Y') }}</time>
                                <span class="min-w-0 flex-1 truncate text-sm text-ink">
                                    {{ $c->is_opening ? __('goals.contribution.opening') : ($c->note ?: '—') }}
                                    @if ($runId)<x-ui.tag class="ml-1">{{ __('web.goals.fromAutosave') }}</x-ui.tag>@endif
                                </span>
                                <span @class(['figures whitespace-nowrap text-sm', 'text-income' => $c->amount->minor > 0, 'text-ink' => $c->amount->minor < 0])><span aria-hidden="true">{{ $c->amount->minor < 0 ? '−' : '+' }}</span><span class="sr-only">{{ $c->amount->minor < 0 ? __('goals.contribution.withdraw') : __('goals.contribution.deposit') }}: </span>{{ $money($c->amount->minor) }}</span>
                                @unless ($archived)
                                    @if ($runId)
                                        <form method="POST" action="{{ route('goals.autosave.reverse', [$goal->id, $runId]) }}" x-data="confirmSubmit" data-confirm="{{ __('goals.contribution.reverseConfirm') }}" x-on:submit="check">
                                            @csrf
                                            <button type="submit" title="{{ __('goals.contribution.reverse') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="undo-2" :size="15" /><span class="sr-only">{{ __('goals.contribution.reverse') }}</span>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('goals.contributions.destroy', [$goal->id, $c->id]) }}" x-data="confirmSubmit" data-confirm="{{ __('goals.contribution.deleteConfirm') }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('goals.contribution.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('goals.contribution.delete') }}</span>
                                            </button>
                                        </form>
                                    @endif
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>

            @if ($runs->isNotEmpty())
                <x-ui.sheet :title="__('web.goals.runsTitle')" id="calismalar">
                    <ul class="divide-y divide-rule">
                        @foreach ($runs as $run)
                            @php
                                $status = $run->reversed_at ? 'reversed' : $run->status;
                            @endphp
                            <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                <span class="w-28 shrink-0 text-ink-2">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $run->period)->locale($locale)->translatedFormat('F Y') }}</span>
                                <span @class(['min-w-0 flex-1', 'text-ink' => $status === 'saved', 'text-ink-3' => $status !== 'saved'])>{{ __('web.goals.runStatus.'.$status) }}</span>
                                @if ($run->amount_minor > 0)
                                    <span @class(['figures', 'line-through text-ink-3' => $run->reversed_at])>{{ $money($run->amount_minor) }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif
        </div>

        <aside class="space-y-8">
            @unless ($archived)
                {{-- Katkı --}}
                <form method="POST" action="{{ route('goals.contributions.store', $goal->id) }}" class="space-y-4" aria-labelledby="katki-baslik">
                    @csrf
                    <x-form-once />
                    <input type="hidden" name="_form" value="katki">
                    <h2 id="katki-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('goals.list.addContribution') }}</h2>
                    <fieldset>
                        <legend class="text-sm font-medium text-ink-2">{{ __('goals.contribution.legend') }}</legend>
                        <div class="mt-1 inline-flex rounded-[3px] border border-rule-strong p-0.5">
                            @foreach (['deposit', 'withdraw'] as $kind)
                                <label class="cursor-pointer rounded-[2px] px-4 py-1.5 text-sm text-ink-2 has-checked:bg-ink has-checked:text-paper has-focus-visible:outline-2 has-focus-visible:outline-accent">
                                    <input type="radio" name="kind" value="{{ $kind }}" class="sr-only" @checked(($katkiOld ? old('kind', 'deposit') : 'deposit') === $kind)>
                                    {{ __('goals.contribution.'.$kind) }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-ui.field name="amount" form="katki" :label="__('goals.contribution.amount', ['currency' => $cur])" inputmode="decimal" autocomplete="off" required :placeholder="__('goals.form.amountPlaceholder')" />
                    <x-ui.field name="date" form="katki" type="date" :label="__('goals.contribution.date')" :value="$today->toDateString()" :max="$today->toDateString()" required />
                    <x-ui.field name="note" form="katki" :label="__('goals.contribution.note').' '.__('goals.contribution.optional')" maxlength="255" />
                    <p class="text-xs text-ink-3">{{ __('goals.contribution.hint') }}</p>
                    <x-ui.button class="w-full">{{ __('goals.contribution.submit') }}</x-ui.button>
                </form>

                {{-- Otomatik birikim --}}
                <section aria-labelledby="otomatik-baslik" class="space-y-4">
                    <h2 id="otomatik-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('goals.list.autosave') }}</h2>
                    @if ($plan)
                        <p class="text-sm text-ink-2">
                            {{ RichText::render(__('goals.autosave.summary', ['day' => $plan->day, 'what' => $plan->mode === GoalAutosave::FIXED ? $money((int) $plan->amount_minor) : __('goals.autosave.percentOfIncome', ['value' => $percentText($plan->percent_bp)])]), $rich) }}@if ($plan->movesMoney()), {{ __('goals.autosave.moves') }}@endif.
                            @if ($plan->paused_at)
                                <x-ui.tag>{{ __('goals.autosave.status.paused') }}</x-ui.tag>
                            @else
                                <span class="block text-xs text-ink-3">{{ __('goals.autosave.next', ['date' => $plan->next_run_on->locale($locale)->translatedFormat('j F Y')]) }}</span>
                            @endif
                            @if ($plan->needsAccounts())
                                <span class="block text-xs text-danger">{{ __('goals.autosave.status.needsAccounts') }}</span>
                            @elseif ($plan->last_status === GoalAutosave::INSUFFICIENT)
                                <span class="block text-xs text-danger">{{ __('goals.autosave.status.insufficient') }}</span>
                            @elseif ($plan->last_status === GoalAutosave::ACCOUNT_UNAVAILABLE)
                                <span class="block text-xs text-danger">{{ __('goals.autosave.status.account') }}</span>
                            @endif
                        </p>
                        <div class="flex flex-wrap gap-2">
                            {{-- Hesabı silinmiş plan sürdürülemez; önce aşağıdaki formda hesap seçilir. --}}
                            @unless ($plan->needsAccounts())
                            <form method="POST" action="{{ route('goals.autosave.update', $goal->id) }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="mode" value="{{ $plan->mode }}">
                                @if ($plan->mode === GoalAutosave::FIXED)
                                    @unless ($masked)<input type="hidden" name="amount" value="{{ MoneyInput::value((int) $plan->amount_minor) }}">@endunless
                                @else
                                    <input type="hidden" name="percent" value="{{ $percentText($plan->percent_bp) }}">
                                @endif
                                <input type="hidden" name="day" value="{{ $plan->day }}">
                                @if ($plan->from_account_id)<input type="hidden" name="from_account_id" value="{{ $plan->from_account_id }}">@endif
                                @if ($plan->to_account_id)<input type="hidden" name="to_account_id" value="{{ $plan->to_account_id }}">@endif
                                @if ($plan->paused_at)
                                    <input type="hidden" name="resume" value="1">
                                    <x-ui.button variant="quiet"><x-icon name="play" :size="15" />{{ __('goals.autosave.resume') }}</x-ui.button>
                                @else
                                    <input type="hidden" name="paused" value="1">
                                    <x-ui.button variant="quiet"><x-icon name="pause" :size="15" />{{ __('goals.autosave.pause') }}</x-ui.button>
                                @endif
                            </form>
                            @endunless
                            <form method="POST" action="{{ route('goals.autosave.destroy', $goal->id) }}" x-data="confirmSubmit" data-confirm="{{ __('goals.autosave.removeConfirm') }}" x-on:submit="check">
                                @csrf
                                @method('DELETE')
                                <x-ui.button variant="danger">{{ __('goals.autosave.remove') }}</x-ui.button>
                            </form>
                        </div>
                    @elseif (! $done)
                        <p class="text-sm text-ink-3">{{ __('web.goals.autosaveNone') }}</p>
                    @endif

                    @unless ($done && ! $plan)
                        <form method="POST" action="{{ route('goals.autosave.update', $goal->id) }}" class="space-y-4" x-data="autosaveForm">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_form" value="otomatik">
                            <fieldset>
                                <legend class="text-sm font-medium text-ink-2">{{ __('goals.autosave.legend') }}</legend>
                                <div class="mt-1 inline-flex rounded-[3px] border border-rule-strong p-0.5">
                                    @foreach ([GoalAutosave::FIXED, GoalAutosave::PERCENT] as $option)
                                        <label class="cursor-pointer rounded-[2px] px-3 py-1.5 text-sm text-ink-2 has-checked:bg-ink has-checked:text-paper has-focus-visible:outline-2 has-focus-visible:outline-accent">
                                            <input type="radio" name="mode" value="{{ $option }}" class="sr-only" @checked($mode === $option) x-on:change="sync">
                                            {{ __('goals.autosave.mode.'.$option) }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('mode', 'autosave')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                            </fieldset>
                            <div x-show="isFixed">
                                <x-ui.field name="amount" id="otomatik-amount" bag="autosave" form="otomatik" :label="__('goals.autosave.amount', ['currency' => $cur])" :value="$plan?->amount_minor && ! $masked ? MoneyInput::value($plan->amount_minor) : null" inputmode="decimal" autocomplete="off" :hint="$plan?->amount_minor && $masked ? __('goals.autosave.keepHint') : __('goals.autosave.fixedHint')" />
                            </div>
                            <div x-show="isPercent">
                                <x-ui.field name="percent" id="otomatik-percent" bag="autosave" form="otomatik" :label="__('goals.autosave.percent')" :value="$percentText($plan?->percent_bp)" inputmode="decimal" autocomplete="off" :hint="__('goals.autosave.percentHint')" />
                            </div>
                            <x-ui.select name="day" id="otomatik-day" bag="autosave" :label="__('goals.autosave.day')">
                                @for ($d = 1; $d <= GoalAutosave::MAX_DAY; $d++)
                                    <option value="{{ $d }}" @selected((int) ($autoOld ? old('day', $plan->day ?? 1) : ($plan->day ?? 1)) === $d)>{{ __('goals.autosave.dayOption', ['day' => $d]) }}</option>
                                @endfor
                            </x-ui.select>
                            @if ($accounts->count() >= 2)
                                <x-ui.select name="from_account_id" id="otomatik-from" bag="autosave" :label="__('goals.autosave.from').' '.__('goals.contribution.optional')">
                                    <option value="">{{ __('goals.autosave.choose') }}</option>
                                    @foreach ($accounts as $a)
                                        <option value="{{ $a->id }}" @selected(($autoOld ? \App\View\OldInput::text('from_account_id') : (string) $plan?->from_account_id) === (string) $a->id)>{{ $a->name }}</option>
                                    @endforeach
                                </x-ui.select>
                                <x-ui.select name="to_account_id" id="otomatik-to" bag="autosave" :label="__('goals.autosave.to').' '.__('goals.contribution.optional')">
                                    <option value="">{{ __('goals.autosave.choose') }}</option>
                                    @foreach ($accounts as $a)
                                        <option value="{{ $a->id }}" @selected(($autoOld ? \App\View\OldInput::text('to_account_id') : (string) $plan?->to_account_id) === (string) $a->id)>{{ $a->name }}</option>
                                    @endforeach
                                </x-ui.select>
                                <p class="text-xs text-ink-3">{{ __('goals.autosave.moveHint') }}</p>
                            @endif
                            @if ($plan?->needsAccounts())
                                @if ($accounts->count() < 2 && $errors->autosave->has('from_account_id'))<p class="text-sm text-danger">{{ $errors->autosave->first('from_account_id') }}</p>@endif
                                <label class="flex items-start gap-2 text-sm text-ink-2">
                                    <input type="checkbox" name="moves_money" value="0" class="mt-0.5 accent-accent" @checked($autoOld && old('moves_money') === '0')>
                                    {{ __('goals.autosave.onlyContribute') }}
                                </label>
                            @elseif ($plan?->paused_at)
                                <input type="hidden" name="paused" value="1">
                            @endif
                            <x-ui.button variant="quiet" class="w-full">{{ __('goals.autosave.submit') }}</x-ui.button>
                        </form>
                    @endunless
                </section>
            @endunless
        </aside>
    </div>
</x-layouts.app>

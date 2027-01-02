{{--
    Kategori kuralları: "kuralı dene" kutusu, denenme sırasıyla kurallar
    (gölgede kalanlar işaretli) ve yanda ekleme/düzeltme formu. Var olan
    kayıtlara uygulama ayrı önizleme sayfasından onaylanır.
--}}
@use('App\Models\TransactionRule')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $form = $editing;
    $money = fn (?int $m, ?string $c) => $m === null ? null : MoneyFormatter::format($m, (string) $c, $locale, $masked);
    $hitId = $probe['rule']?->id ?? null;
    $old = fn (string $field, $fallback) => old($field, $fallback);
    $narrowOpen = $form && ($form->type || $form->account_id || $form->hasAmountCondition())
        || $errors->hasAny(['type', 'account_id', 'amount_min', 'amount_max', 'priority']);
@endphp
<x-layouts.app :title="__('rules.title')">
    <x-ui.page-header :title="__('rules.title')" :note="__('rules.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            <section aria-labelledby="dene-baslik" class="rounded-[4px] border border-rule bg-sheet p-4">
                <h2 id="dene-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('rules.probe.title') }}</h2>
                <form method="GET" action="{{ route('rules.index') }}" class="mt-2 flex gap-2" role="search">
                    <label for="dene" class="sr-only">{{ __('rules.probe.title') }}</label>
                    <input id="dene" name="dene" type="search" value="{{ $probe['text'] ?? '' }}" maxlength="200" autocomplete="off"
                        placeholder="{{ __('rules.probe.placeholder') }}" aria-describedby="dene-sonuc"
                        class="block w-full min-w-0 rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-ink placeholder:text-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent">
                    <x-ui.button variant="quiet">{{ __('web.rules.probeSubmit') }}</x-ui.button>
                </form>
                <p id="dene-sonuc" class="mt-2 text-sm" role="status">
                    @if ($probe === null)
                        <span class="text-ink-3">{{ __('rules.probe.hint') }}</span>
                    @elseif ($probe['rule'])
                        <span class="text-ink">{{ __('web.rules.probeHit', ['name' => $probe['rule']->name, 'category' => $probe['rule']->category->name ?? '—']) }}</span>
                        @if ($probe['rule']->rename_to)<span class="text-ink-2"> · {{ __('rules.probe.renamed', ['name' => $probe['rule']->rename_to]) }}</span>@endif
                    @elseif ($probe['category'])
                        <span class="text-ink-2">{{ __('rules.probe.byHistory', ['category' => $probe['category']]) }}</span>
                    @else
                        <span class="text-ink-2">{{ __('rules.probe.none') }}</span>
                    @endif
                </p>
            </section>

            @if ($rules->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('rules.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('rules.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <x-ui.sheet :title="__('rules.list.title')" id="kurallar">
                    <x-slot:aside><span class="text-xs text-ink-3">{{ __('rules.list.order') }}</span></x-slot:aside>
                    <ol class="divide-y divide-rule">
                        @foreach ($rules as $rule)
                            @php
                                $min = $money($rule->amount_min_minor, $rule->currency);
                                $max = $money($rule->amount_max_minor, $rule->currency);
                                $shadow = $shadows[$rule->id] ?? null;
                            @endphp
                            <li @class(['px-4 py-3', 'bg-accent/5' => $hitId === $rule->id || $form?->id === $rule->id, 'text-ink-3' => ! $rule->is_active])
                                @if ($hitId === $rule->id) aria-current="true" @endif>
                                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <span class="figures w-full shrink-0 text-xs text-ink-3 sm:w-14">{{ __('web.rules.priority', ['n' => $rule->priority]) }}</span>
                                    <span @class(['min-w-0 flex-1 font-medium break-words', 'text-ink' => $rule->is_active])>{{ $rule->name }}</span>
                                    @unless ($rule->is_active)<x-ui.tag>{{ __('rules.list.inactive') }}</x-ui.tag>@endunless
                                    <span class="flex gap-0.5">
                                        <a href="{{ route('rules.preview', $rule->id) }}" title="{{ __('rules.list.apply') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <x-icon name="wand-sparkles" :size="15" /><span class="sr-only">{{ __('rules.list.applyItem', ['name' => $rule->name]) }}</span>
                                        </a>
                                        <a href="{{ route('rules.index', ['duzenle' => $rule->id]) }}#kural-baslik" title="{{ __('rules.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('rules.list.editItem', ['name' => $rule->name]) }}</span>
                                        </a>
                                        <form method="POST" action="{{ route('rules.toggle', $rule->id) }}">
                                            @csrf
                                            <input type="hidden" name="is_active" value="{{ $rule->is_active ? 0 : 1 }}">
                                            <button type="submit" title="{{ $rule->is_active ? __('rules.list.pause') : __('rules.list.resume') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                                <x-icon :name="$rule->is_active ? 'pause' : 'play'" :size="15" /><span class="sr-only">{{ $rule->is_active ? __('rules.list.pause') : __('rules.list.resume') }}: {{ $rule->name }}</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('rules.destroy', $rule->id) }}" x-data="confirmSubmit" data-confirm="{{ __('rules.toast.confirmDelete', ['name' => $rule->name]) }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('rules.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('rules.list.deleteItem', ['name' => $rule->name]) }}</span>
                                            </button>
                                        </form>
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-ink-2 sm:pl-[4.25rem]">
                                    {{ __('rules.sentence.'.$rule->match_type) }} <span class="font-medium text-ink">“{{ $rule->pattern }}”</span>
                                    @if ($rule->type) · {{ __('rules.sentence.'.$rule->type) }}@endif
                                    @if ($rule->account_id) · {{ __('rules.sentence.account', ['name' => $rule->account->name ?? '—']) }}@endif
                                    @if ($min !== null && $max !== null) · {{ __('rules.sentence.between', ['min' => $min, 'max' => $max]) }}
                                    @elseif ($min !== null) · {{ __('rules.sentence.atLeast', ['min' => $min]) }}
                                    @elseif ($max !== null) · {{ __('rules.sentence.atMost', ['max' => $max]) }}
                                    @endif
                                    → <span class="font-medium text-ink">{{ $rule->category->name ?? '—' }}</span>
                                    @if ($rule->project) · {{ __('projects.transaction.filtered') }} {{ $rule->project->name }}@endif
                                    @if ($rule->rename_to) {{ __('rules.sentence.rename', ['name' => $rule->rename_to]) }}@endif
                                </p>
                                @if ($shadow)
                                    <p class="mt-1 flex gap-1.5 text-xs text-danger sm:pl-[4.25rem]"><x-icon name="triangle-alert" :size="14" class="mt-px shrink-0" />{{ __('web.rules.shadowed', ['name' => $shadow->name]) }}</p>
                                @endif
                                @if ($rule->last_applied_at)
                                    <p class="mt-1 text-xs text-ink-3 sm:pl-[4.25rem]">{{ __('rules.list.lastApplied', ['date' => $rule->last_applied_at->locale($locale)->translatedFormat('j F Y')]) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-ui.sheet>
            @endif
        </div>

        <aside class="side-column">
            <form method="POST" action="{{ $form ? route('rules.update', $form->id) : route('rules.store') }}" class="space-y-4" aria-labelledby="kural-baslik">
                @csrf
                @if ($form)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="kural-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('rules.form.editTitle') : __('rules.form.createTitle') }}</h2>
                <x-ui.field name="name" :label="__('rules.form.name')" :value="$form?->name" maxlength="100" required :placeholder="__('rules.form.namePlaceholder')" :autofocus="(bool) $form" />
                <x-ui.select name="match_type" :label="__('rules.form.matchType')">
                    @foreach (TransactionRule::MATCH_TYPES as $m)
                        <option value="{{ $m }}" @selected($old('match_type', $form->match_type ?? TransactionRule::CONTAINS) === $m)>{{ __('rules.sentence.'.$m) }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="pattern" :label="__('rules.form.pattern')" :value="$form?->pattern ?? ($probe['text'] ?? null)" maxlength="100" required :placeholder="__('rules.form.patternPlaceholder')" :hint="__('rules.form.patternHint')" />
                <x-ui.select name="category_id" :label="__('rules.form.category')" required>
                    <option value="">{{ __('rules.form.categoryPlaceholder') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(\App\View\OldInput::text('category_id', $form?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </x-ui.select>
                @include('projects._select', ['selected' => $form?->project_id, 'hint' => __('projects.auto.ruleHint')])
                <x-ui.field name="rename_to" :label="__('rules.form.renameTo').' '.__('rules.form.optional')" :value="$form?->rename_to" maxlength="200" :placeholder="__('rules.form.renamePlaceholder')" />

                <details @if ($narrowOpen) open @endif class="group rounded-[3px] border border-rule">
                    <summary class="cursor-pointer px-3 py-2 text-sm font-medium text-ink-2 hover:text-ink">{{ __('rules.form.narrow') }}</summary>
                    <div class="space-y-4 border-t border-rule p-3">
                        <x-ui.select name="type" :label="__('rules.form.type')">
                            <option value="">{{ __('rules.form.anyType') }}</option>
                            @foreach (['expense', 'income'] as $t)
                                <option value="{{ $t }}" @selected($old('type', $form?->type) === $t)>{{ __('rules.sentence.'.$t) }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.select name="account_id" :label="__('rules.form.account')">
                            <option value="">{{ __('rules.form.anyAccount') }}</option>
                            @foreach ($accounts as $a)
                                <option value="{{ $a->id }}" @selected(\App\View\OldInput::text('account_id', $form?->account_id) === (string) $a->id)>{{ $a->name }} · {{ $a->currency }}</option>
                            @endforeach
                        </x-ui.select>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.field name="amount_min" :label="__('rules.form.amountMin', ['currency' => $form->currency ?? $currency])" :value="$form?->amount_min_minor !== null ? MoneyInput::value($form->amount_min_minor) : null" inputmode="decimal" autocomplete="off" />
                            <x-ui.field name="amount_max" :label="__('rules.form.amountMax', ['currency' => $form->currency ?? $currency])" :value="$form?->amount_max_minor !== null ? MoneyInput::value($form->amount_max_minor) : null" inputmode="decimal" autocomplete="off" />
                        </div>
                        <x-ui.field name="priority" type="number" :label="__('rules.form.priority')" :value="$form->priority ?? 100" min="1" max="1000" inputmode="numeric" :hint="__('rules.form.priorityHint')" />
                    </div>
                </details>

                <label class="flex items-center gap-2 text-sm text-ink-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-4 accent-[var(--color-accent)]" @checked((bool) $old('is_active', $form->is_active ?? true))>
                    {{ __('web.rules.activeLabel') }}
                </label>

                <div class="flex items-center gap-3">
                    <x-ui.button>{{ $form ? __('rules.form.save') : __('rules.form.submit') }}</x-ui.button>
                    @if ($form)
                        <x-ui.button variant="link" :href="route('rules.index')">{{ __('rules.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>
        </aside>
    </div>
</x-layouts.app>

{{--
    Bütçeler, ay ay. Her satır: harcama / sınır, durum etiketi, ay ilerlemesi
    kesik çizgili çubuk, bu ay için hız tahmini ve günlük pay. Formlar
    JavaScript olmadan çalışır.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@use('App\View\RichText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $minor, string $code) => MoneyFormatter::format(abs($minor), $code, $locale, $masked);
    $isCurrent = $month->equalTo($today->startOfMonth());
    $form = $editing;
@endphp
<x-layouts.app :title="__('budgets.header.title')">
    <x-ui.page-header :title="__('budgets.header.title')" :note="__('budgets.header.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div>
            <nav aria-label="{{ __('budgets.form.month') }}" class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <a href="{{ route('budgets.index', ['ay' => $previous->format('Y-m')]) }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">
                    <x-icon name="chevron-left" :size="16" />{{ __('web.budgets.previous') }}
                </a>
                <h2 class="font-serif text-xl font-semibold text-ink" aria-live="polite">{{ $month->locale($locale)->translatedFormat('F Y') }}</h2>
                <span class="flex items-center gap-3">
                    @unless ($isCurrent)
                        <a href="{{ route('budgets.index') }}" class="text-sm text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('web.budgets.thisMonth') }}</a>
                    @endunless
                    <a href="{{ route('budgets.index', ['ay' => $next->format('Y-m')]) }}" class="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">
                        {{ __('web.budgets.next') }}<x-icon name="chevron-right" :size="16" />
                    </a>
                </span>
            </nav>

            @if ($copyable > 0)
                <form method="POST" action="{{ route('budgets.copy') }}" class="mb-4">
                    @csrf
                    <input type="hidden" name="ay" value="{{ $month->format('Y-m') }}">
                    <x-ui.button variant="quiet"><x-icon name="copy" :size="15" />{{ __('web.budgets.copy', ['count' => $copyable]) }}</x-ui.button>
                </form>
            @endif

            @if ($rows->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('budgets.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('budgets.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('budgets.list.ariaLabel') }}" class="divide-y divide-rule rounded-[4px] border border-rule bg-sheet">
                    @foreach ($rows as $row)
                        @php
                            $b = $row['budget'];
                            $p = $row['pace'];
                            $code = $row['currency'];
                        @endphp
                        <li @if ($editing?->id === $b->id) aria-current="true" @endif @class(['px-4 py-4', 'bg-paper-2' => $editing?->id === $b->id])>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span class="min-w-0 flex-1 font-medium break-words text-ink">{{ $row['name'] }}</span>
                                @switch($p['state'])
                                    @case('exceeded')<x-ui.tag tone="bad">{{ __('budgets.list.exceededTag') }}</x-ui.tag>@break
                                    @case('pace')<x-ui.tag tone="accent">{{ __('web.budgets.paceTag') }}</x-ui.tag>@break
                                    @case('near')<x-ui.tag tone="accent">{{ __('budgets.list.nearTag') }}</x-ui.tag>@break
                                @endswitch
                                @if ($p['phase'] === 'past')<x-ui.tag>{{ __('web.budgets.final') }}</x-ui.tag>@endif
                                @if ($p['phase'] === 'future')<x-ui.tag>{{ __('web.budgets.planned') }}</x-ui.tag>@endif
                                <span class="flex gap-0.5">
                                    <a href="{{ route('budgets.index', ['ay' => $month->format('Y-m'), 'duzenle' => $b->id]) }}#butce-baslik" title="{{ __('budgets.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('budgets.list.editSr', ['name' => $row['name']]) }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('budgets.destroy', $b->id) }}" x-data="confirmSubmit" data-confirm="{{ __('budgets.toast.deleteConfirm') }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('budgets.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('budgets.list.deleteSr', ['name' => $row['name']]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </div>

                            <div class="relative mt-2 h-2 rounded-full bg-paper-2" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min($p['percent'], 100) }}"
                                aria-label="{{ __('budgets.list.usageLabel', ['name' => $row['name']]) }}" aria-valuetext="%{{ $p['percent'] }}">
                                <span @class(['absolute inset-y-0 left-0 rounded-full', 'bg-danger' => $p['state'] === 'exceeded', 'bg-ink' => $p['state'] !== 'exceeded']) style="width: {{ min($p['percent'], 100) }}%"></span>
                                @if ($p['progress'] !== null)
                                    <span class="absolute -inset-y-1 border-l-2 border-dashed border-accent" style="left: {{ $p['progress'] }}%" aria-hidden="true"></span>
                                @endif
                            </div>

                            <p class="mt-2 flex flex-wrap justify-between gap-x-4 gap-y-1 text-sm text-ink-2">
                                <span>{{ RichText::render(__('budgets.list.spentOfLimit', ['spent' => $money($p['spent'], $code), 'limit' => $money($p['limit'], $code)]), ['ink' => fn ($inner) => '<span class="figures font-medium text-ink">'.$inner.'</span>']) }}</span>
                                <span @class(['figures', 'text-danger' => $p['remaining'] < 0])>
                                    {{ $p['remaining'] < 0 ? __('budgets.list.exceededBy', ['amount' => $money($p['remaining'], $code)]) : __('budgets.list.remaining', ['amount' => $money($p['remaining'], $code)]) }}
                                </span>
                            </p>
                            @if ($p['phase'] === 'current' && $p['spent'] > 0)
                                <p class="mt-1 flex flex-wrap justify-between gap-x-4 text-xs text-ink-3">
                                    <span @class(['text-accent' => $p['state'] === 'pace'])>{{ __('web.budgets.pace', ['amount' => $money($p['projected'], $code)]) }}</span>
                                    @if ($p['dailyLeft'] > 0)
                                        <span>{{ __('web.budgets.dailyLeft', ['amount' => $money($p['dailyLeft'], $code)]) }}</span>
                                    @endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <aside>
            <form method="POST" action="{{ $form ? route('budgets.update', $form->id) : route('budgets.store') }}" class="space-y-4" aria-labelledby="butce-baslik">
                @csrf
                @if ($form)
                    @method('PUT')
                @endif
                <h2 id="butce-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('budgets.form.titleEdit') : __('budgets.form.titleNew') }}</h2>
                @if ($categories->isEmpty())
                    <p class="text-sm text-ink-2">{{ __('web.budgets.allBudgeted') }}</p>
                @else
                    <x-ui.select name="category_id" :label="__('budgets.form.category')" required>
                        <option value="">{{ __('budgets.form.categoryPlaceholder') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id', $form?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="amount" :label="__('budgets.form.amount', ['currency' => $form?->amount->currency->value ?? $currency])"
                        :value="$form ? MoneyInput::value($form->amount->minor) : null" inputmode="decimal" autocomplete="off" required
                        :placeholder="__('budgets.form.amountPlaceholder')" :autofocus="(bool) $form" />
                    <x-ui.field name="month" type="month" :label="__('budgets.form.month')" :value="$form?->month->format('Y-m') ?? $month->format('Y-m')" required />
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ $form ? __('budgets.form.update') : __('budgets.form.create') }}</x-ui.button>
                        @if ($form)
                            <x-ui.button variant="link" :href="route('budgets.index', ['ay' => $month->format('Y-m')])">{{ __('budgets.form.cancel') }}</x-ui.button>
                        @endif
                    </div>
                @endif
            </form>
        </aside>
    </div>
</x-layouts.app>

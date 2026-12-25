{{--
    Hedefler: açık hedefler (ilerleme, aylık gereken, bitiş tahmini), arşiv ve
    yanda oluşturma/düzeltme formu. Ayrıntılar hedef sayfasında.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@use('App\View\RichText')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $form = $editing;
    $rich = ['ink' => fn ($i) => '<span class="figures font-medium text-ink">'.$i.'</span>', 'b' => fn ($i) => '<strong class="figures font-semibold text-ink">'.$i.'</strong>'];
@endphp
<x-layouts.app :title="__('goals.header.title')">
    <x-ui.page-header :title="__('goals.header.title')" :note="__('goals.header.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            @if ($active->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('goals.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('goals.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('goals.list.ariaLabel') }}" class="space-y-4">
                    @foreach ($active as $goal)
                        @php
                            $cur = $goal->currency;
                            $saved = $goal->current_amount->minor;
                            $target = $goal->target_amount->minor;
                            $pct = $target > 0 ? min(100, intdiv($saved * 100, $target)) : 0;
                            $done = $goal->remaining()->isZero();
                            $money = fn (int $m) => MoneyFormatter::format($m, $cur, $locale, $masked);
                            $end = $goal->end_date->locale($locale)->translatedFormat('j F Y');
                        @endphp
                        <li @if ($editing?->id === $goal->id) aria-current="true" @endif @class(['rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $goal->id])>
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <a href="{{ route('goals.show', $goal->id) }}" class="min-w-0 flex-1 font-serif text-lg font-semibold break-words text-ink hover:text-accent">
                                    {{ $goal->title }}<span class="sr-only"> — {{ __('web.goals.open') }}</span>
                                </a>
                                @if ($done)<x-ui.tag tone="good">{{ __('goals.list.completedTag') }}</x-ui.tag>@endif
                                @if ($goal->autosave)<x-ui.tag>{{ __('goals.list.autosave') }}</x-ui.tag>@endif
                                <span class="flex gap-0.5">
                                    <a href="{{ route('goals.index', ['duzenle' => $goal->id]) }}#hedef-baslik" title="{{ __('goals.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('goals.list.editSr', ['name' => $goal->title]) }}</span>
                                    </a>
                                    <form method="POST" action="{{ route('goals.destroy', $goal->id) }}" x-data="confirmSubmit" data-confirm="{{ __('goals.toast.deleteConfirm') }}" x-on:submit="check">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="{{ __('goals.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                            <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('goals.list.deleteSr', ['name' => $goal->title]) }}</span>
                                        </button>
                                    </form>
                                </span>
                            </div>

                            <p class="figures mt-2 text-sm text-ink-2">
                                <span class="font-semibold text-ink">{{ $money($saved) }}</span> / {{ $money($target) }}
                                <span class="text-ink-3">· {{ MoneyFormatter::percent($pct, $locale) }}</span>
                            </p>
                            <div class="mt-1.5 h-2 rounded-full bg-paper-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ __('goals.list.progressLabel', ['name' => $goal->title]) }}">
                                <span @class(['block h-full rounded-full', 'bg-income' => $done, 'bg-accent' => ! $done]) style="width: {{ $pct }}%"></span>
                            </div>

                            <p class="mt-2 text-sm text-ink-2">
                                @if ($done)
                                    {{ __('goals.list.reached', ['date' => $end]) }}
                                @else
                                    {{ RichText::render(__('goals.list.remaining', ['left' => $money($goal->remaining()->minor), 'date' => $end, 'monthly' => $money($goal->monthlyNeeded()->minor)]), $rich) }}
                                @endif
                            </p>
                            @unless ($done || $masked)
                                <p class="mt-1 text-xs text-ink-3">@include('goals.partials.forecast', ['f' => $forecasts[$goal->id]])</p>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($archived->isNotEmpty())
                <x-ui.sheet :title="__('goals.archived.title')" id="arsiv">
                    <p class="px-4 pt-3 text-xs text-ink-3">{{ __('goals.archived.note') }}</p>
                    <ul class="divide-y divide-rule">
                        @foreach ($archived as $goal)
                            <li class="flex items-center gap-4 px-4 py-3 text-ink-2">
                                <a href="{{ route('goals.show', $goal->id) }}" class="min-w-0 flex-1 truncate hover:text-ink">{{ $goal->title }}</a>
                                <x-ui.amount :minor="$goal->current_amount->minor" :currency="$goal->currency" class="text-sm" />
                                <form method="POST" action="{{ route('goals.restore', $goal->id) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-[3px] p-1.5 text-xs text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="archive-restore" :size="15" />{{ __('goals.archived.restore') }}<span class="sr-only">: {{ $goal->title }}</span>
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif
        </div>

        <aside>
            <form method="POST" action="{{ $form ? route('goals.update', $form->id) : route('goals.store') }}" class="space-y-4" aria-labelledby="hedef-baslik">
                @csrf
                @if ($form)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="hedef-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $form ? __('goals.form.titleEdit') : __('goals.form.titleNew') }}</h2>
                <x-ui.field name="title" :label="__('goals.form.title')" :value="$form?->title" maxlength="255" required :placeholder="__('goals.form.titlePlaceholder')" :autofocus="(bool) $form" />
                <x-ui.field name="target_amount" :label="__('goals.form.target', ['currency' => $form?->currency ?? $currency])"
                    :value="$form ? MoneyInput::value($form->target_amount->minor) : null" inputmode="decimal" autocomplete="off" required :placeholder="__('goals.form.amountPlaceholder')" />
                @unless ($form)
                    <x-ui.field name="current_amount" :label="__('goals.form.current')" inputmode="decimal" autocomplete="off" :placeholder="__('goals.form.amountPlaceholder')" :hint="__('goals.form.currentHint')" />
                @endunless
                <x-ui.field name="end_date" type="date" :label="__('goals.form.endDate')" :value="$form?->end_date->toDateString()" :min="$today->addDay()->toDateString()" required />
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ $form ? __('goals.form.update') : __('goals.form.create') }}</x-ui.button>
                    @if ($form)
                        <x-ui.button variant="link" :href="route('goals.index')">{{ __('goals.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>
        </aside>
    </div>
</x-layouts.app>

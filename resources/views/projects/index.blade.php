{{-- Projelerim (ADR 0066): projeler toplam maliyetleriyle, yanda ekleme/düzenleme formu. --}}
@use('App\Models\Project')
@use('App\View\OldInput')
@use('App\Domain\Money\Currency')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\Privacy')
@php
    $kind = OldInput::text('kind', $editing?->kind ?? Project::LIMITED);
    $budgetCurrency = OldInput::text('budget_currency', $editing?->budget_currency ?? auth()->user()->currency);
    [$locale, $masked] = [app()->getLocale(), Privacy::enabled()];
@endphp
<x-layouts.app :title="__('projects.title')">
    <x-ui.page-header :title="__('projects.title')" :note="__('projects.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        @if ($projects->isEmpty())
            <x-ui.sheet>
                <div class="p-6">
                    <p class="font-serif text-lg text-ink">{{ __('projects.list.emptyTitle') }}</p>
                    <p class="mt-1 text-sm text-ink-2">{{ __('projects.list.emptyHint') }}</p>
                </div>
            </x-ui.sheet>
        @else
            <ul aria-label="{{ __('projects.list.label') }}" class="space-y-4 self-start">
                @foreach ($projects as $project)
                    <li @if ($editing?->id === $project->id) aria-current="true" @endif @class(['rounded-[4px] border border-rule bg-sheet p-4', 'ring-2 ring-accent/50' => $editing?->id === $project->id])>
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <a href="{{ route('projects.show', $project->id) }}" class="min-w-0 flex-1 font-serif text-lg font-semibold break-words text-ink hover:text-accent">{{ $project->name }}</a>
                            @if ($project->isFinished())<x-ui.tag>{{ __('projects.finished') }}</x-ui.tag>@endif
                            <span class="flex gap-0.5">
                                <a href="{{ route('projects.index', ['duzenle' => $project->id]) }}#proje-baslik" title="{{ __('projects.list.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                    <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('projects.list.editSr', ['name' => $project->name]) }}</span>
                                </a>
                                <form method="POST" action="{{ route('projects.destroy', $project->id) }}" x-data="confirmSubmit" data-confirm="{{ __('projects.list.confirmDelete') }}" x-on:submit="check">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="{{ __('projects.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                        <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('projects.list.deleteSr', ['name' => $project->name]) }}</span>
                                    </button>
                                </form>
                            </span>
                        </div>
                        <p class="text-xs text-ink-3">@include('projects._dates')</p>
                        @isset($budgets[$project->id])
                            <div class="mt-2">@include('projects._budget', ['b' => $budgets[$project->id], 'money' => fn (int $m) => MoneyFormatter::format($m, $budgets[$project->id]['currency'], $locale, $masked)])</div>
                        @endisset
                        @forelse ($totals[$project->id] ?? [] as $currency => $t)
                            <p class="mt-2 text-sm text-ink-2">@isset($budgets[$project->id]){{ __('projects.show.net') }}: @endisset<x-ui.amount :minor="$t['spent'] - $t['refunded']" :currency="$currency" class="font-semibold" /> · {{ trans_choice('projects.list.count', $t['count'], ['count' => $t['count']]) }}</p>
                        @empty
                            <p class="mt-2 text-sm text-ink-3">{{ __('projects.list.none') }}</p>
                        @endforelse
                    </li>
                @endforeach
            </ul>
        @endif

        <aside class="side-column">
            <form method="POST" action="{{ $editing ? route('projects.update', $editing->id) : route('projects.store') }}" class="space-y-4" aria-labelledby="proje-baslik">
                @csrf
                @if ($editing)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="proje-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ $editing ? __('projects.form.titleEdit') : __('projects.form.titleNew') }}</h2>
                <x-ui.field name="name" :label="__('projects.form.name')" :value="$editing?->name" maxlength="80" required :placeholder="__('projects.form.namePlaceholder')" :autofocus="(bool) $editing" />
                <fieldset>
                    <legend class="text-sm font-medium text-ink-2">{{ __('projects.form.kind') }}</legend>
                    @foreach (Project::KINDS as $option)
                        <label class="mt-2 flex items-start gap-2 text-sm text-ink">
                            <input type="radio" name="kind" value="{{ $option }}" class="mt-1 accent-accent" @checked($kind === $option)>
                            <span>{{ __('projects.kinds.'.$option) }}<span class="block text-xs text-ink-3">{{ __('projects.kindHints.'.$option) }}</span></span>
                        </label>
                    @endforeach
                    @error('kind')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </fieldset>
                <x-ui.field name="starts_on" type="date" :label="__('projects.form.starts')" :value="$editing?->starts_on?->toDateString()" />
                <x-ui.field name="ends_on" type="date" :label="__('projects.form.ends')" :value="$editing?->ends_on?->toDateString()" :hint="__('projects.form.endsHint')" />
                <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
                    <x-ui.field name="budget" :label="__('projects.form.budget')" :value="$editing?->budget_minor === null ? null : MoneyInput::value($editing->budget_minor)" inputmode="decimal" autocomplete="off" :placeholder="__('transactions.form.amountPlaceholder')" :hint="__('projects.form.budgetHint')" />
                    <x-ui.select name="budget_currency" :label="__('projects.form.currency')">
                        @foreach (Currency::codes() as $c)<option value="{{ $c }}" @selected($c === $budgetCurrency)>{{ $c }}</option>@endforeach
                    </x-ui.select>
                </div>
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ $editing ? __('projects.form.update') : __('projects.form.create') }}</x-ui.button>
                    @if ($editing)
                        <x-ui.button variant="link" :href="route('projects.index')">{{ __('projects.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>
        </aside>
    </div>
</x-layouts.app>

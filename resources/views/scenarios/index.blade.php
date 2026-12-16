{{--
    Senaryolar (ADR 0035): her para birimi için mevcut plan ve senaryolar alt
    alta, aynı ölçülerle; yanda yeni senaryo formu.
--}}
@use('App\Services\Planning\Scenarios\Scenarios')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $date = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat('j M Y');
    $tones = ['ok' => 'good', 'tight' => 'accent', 'short' => 'bad'];
    $own = (string) auth()->user()->currency;
@endphp
<x-layouts.app :title="__('scenarios.title')">
    <x-ui.page-header :title="__('scenarios.title')" :note="__('scenarios.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            @if ($groups === [])
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('scenarios.list.emptyTitle') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('scenarios.list.emptyHint') }}</p>
                    </div>
                </x-ui.sheet>
            @endif
            @foreach ($groups as $cur => $group)
                @php
                    $money = fn (int $m) => MoneyFormatter::format($m, $cur, $locale, $masked);
                @endphp
                <x-ui.sheet :title="__('scenarios.list.title', ['currency' => $cur])" :id="'senaryo-'.$cur">
                    <x-slot:aside><span class="text-xs text-ink-3">{{ __('scenarios.list.horizon', ['months' => $months]) }}</span></x-slot:aside>
                    <ul class="divide-y divide-rule">
                        @if ($group['plan'])
                            <li class="bg-paper-2 px-4 py-3">
                                <p class="flex flex-wrap items-baseline gap-2 font-medium text-ink">
                                    {{ __('scenarios.plan') }}
                                    <x-ui.tag :tone="$tones[$group['plan']['verdict']]">{{ __('scenarios.verdict.'.$group['plan']['verdict'].'.tag') }}</x-ui.tag>
                                </p>
                                @include('scenarios.partials.figures', ['r' => $group['plan'], 'diff' => null])
                            </li>
                        @endif
                        @foreach ($group['rows'] as ['scenario' => $s, 'result' => $r])
                            <li class="px-4 py-3">
                                <div class="flex items-start gap-2">
                                    <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-1">
                                        <a href="{{ route('scenarios.show', $s->id) }}" class="min-w-0 font-medium break-words text-ink underline decoration-rule-strong underline-offset-2 hover:text-accent">{{ $s->name }}</a>
                                        @if ($r)
                                            <x-ui.tag :tone="$tones[$r['verdict']]">{{ __('scenarios.verdict.'.$r['verdict'].'.tag') }}</x-ui.tag>
                                        @endif
                                        <span class="text-xs text-ink-3">{{ trans_choice('scenarios.list.changes', $s->adjustments->count()) }}</span>
                                    </div>
                                    <span class="flex shrink-0 gap-0.5">
                                        <form method="POST" action="{{ route('scenarios.copy', $s->id) }}">
                                            @csrf
                                            <x-form-once />
                                            <button type="submit" title="{{ __('scenarios.list.copy') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                                <x-icon name="copy" :size="15" /><span class="sr-only">{{ __('scenarios.list.copySr', ['name' => $s->name]) }}</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('scenarios.destroy', $s->id) }}" x-data="confirmSubmit" data-confirm="{{ __('scenarios.list.confirmDelete', ['name' => $s->name]) }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('scenarios.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('scenarios.list.deleteSr', ['name' => $s->name]) }}</span>
                                            </button>
                                        </form>
                                    </span>
                                </div>
                                @if ($r)
                                    @include('scenarios.partials.figures', ['r' => $r, 'diff' => $r['diff_minor']])
                                @else
                                    <p class="mt-1 text-sm text-ink-2">{{ __('scenarios.list.noForecast') }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endforeach
        </div>

        <aside>
            @if ($currencies->isEmpty())
                <x-ui.alert tone="info">
                    {{ __('scenarios.form.needAccount') }}
                    <a href="{{ route('accounts.index') }}#hesap-baslik" class="font-medium underline">{{ __('cashflow.empty.action') }}</a>
                </x-ui.alert>
            @else
                <form method="POST" action="{{ route('scenarios.store') }}" class="space-y-4" aria-labelledby="yeni-senaryo-baslik">
                    @csrf
                    <x-form-once />
                    <h2 id="yeni-senaryo-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('scenarios.form.title') }}</h2>
                    <x-ui.select name="template" :label="__('scenarios.form.template')" :hint="__('scenarios.form.templateHint')">
                        @foreach (Scenarios::TEMPLATES as $t)
                            <option value="{{ $t }}" @selected(old('template', 'purchase') === $t)>{{ __('scenarios.template.'.$t.'.label') }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="name" :label="__('scenarios.form.name')" maxlength="80" autocomplete="off" />
                    @if ($currencies->count() > 1)
                        <x-ui.select name="currency" :label="__('scenarios.form.currency')">
                            @foreach ($currencies as $c)
                                <option value="{{ $c }}" @selected(old('currency', $own) === $c)>{{ $c }}</option>
                            @endforeach
                        </x-ui.select>
                    @else
                        <input type="hidden" name="currency" value="{{ $currencies->first() }}">
                    @endif
                    <x-ui.button>{{ __('scenarios.form.submit') }}</x-ui.button>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.app>

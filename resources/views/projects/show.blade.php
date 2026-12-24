{{-- Proje (ADR 0066): para birimi başına maliyet, kategoriler, süren projede aylar, son işlemler. --}}
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@use('Carbon\CarbonImmutable')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
@endphp
<x-layouts.app :title="$project->name">
    <p class="mb-2 text-sm"><a href="{{ route('projects.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('projects.back') }}</a></p>
    <x-ui.page-header :title="$project->name">
        <x-slot:action>
            <div class="flex flex-wrap gap-2">
                <x-ui.button variant="quiet" :href="route('projects.index', ['duzenle' => $project->id]).'#proje-baslik'"><x-icon name="pencil" :size="16" />{{ __('projects.list.edit') }}</x-ui.button>
                <x-ui.button variant="quiet" :href="route('projects.candidates', $project->id)">{{ __('projects.link.title') }}</x-ui.button>
                <x-ui.button :href="route('transactions.create', ['proje' => $project->id])"><x-icon name="plus" :size="16" />{{ __('projects.show.addTransaction') }}</x-ui.button>
            </div>
        </x-slot:action>
    </x-ui.page-header>
    <p class="-mt-3 mb-6 text-sm text-ink-2">@include('projects._dates')@if ($project->isFinished()) <x-ui.tag class="ml-1">{{ __('projects.finished') }}</x-ui.tag>@endif</p>

    @if ($budget !== null)
        @php
            $money = fn (int $m) => MoneyFormatter::format($m, $budget['currency'], $locale, $masked);
        @endphp
        <x-ui.sheet :title="__('projects.budget.title')" class="mb-6" id="butce">
            <div class="p-4">
                @include('projects._budget', ['b' => $budget])
                @if ($budget['upcoming'] > 0)<p class="mt-1 text-sm text-ink-2">{{ __('projects.budget.upcoming', ['amount' => $money($budget['upcoming'])]) }}</p>@endif
                @if ($budget['daily'] > 0)
                    <p class="mt-1 text-sm text-ink">{{ trans_choice('projects.budget.daily', $budget['days'], ['count' => $budget['days'], 'amount' => $money($budget['daily'])]) }}</p>
                @elseif ($budget['daily'] === 0 && $budget['remaining'] >= 0)
                    <p class="mt-1 text-sm text-ink">{{ __('projects.budget.nothingLeft') }}</p>
                @endif
                @if (array_diff(array_keys($report), [$budget['currency']]) !== [])<p class="mt-1 text-xs text-ink-3">{{ __('projects.budget.otherCurrencies', ['currency' => $budget['currency']]) }}</p>@endif
            </div>
        </x-ui.sheet>
    @endif

    @if ($report === [])
        <x-ui.sheet><p class="p-6 text-sm text-ink-2">{{ __('projects.show.empty') }}</p></x-ui.sheet>
    @endif

    @foreach ($report as $currency => $r)
        @php
            $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
            $sets = ['categories' => array_map(fn ($c) => [$c['name'], $c['minor']], $r['categories'])];
            if ($project->isOngoing()) {
                $sets['months'] = array_map(fn ($m) => [CarbonImmutable::parse($m['month'].'-01')->locale($locale)->translatedFormat('F Y'), $m['minor']], array_reverse($r['months']));
            }
            $shown = count($r['months']);
        @endphp
        <section class="mb-8" @if (count($report) > 1) aria-label="{{ $currency }}" @endif>
            <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.stat :label="__('projects.show.net')" :value="$money($r['net'])" :note="$r['refunded'] > 0 ? __('projects.show.refunds', ['spent' => $money($r['spent']), 'refunded' => $money($r['refunded'])]) : trans_choice('projects.list.count', $r['count'], ['count' => $r['count']])" />
                @if ($r['daily'] !== null)
                    <x-ui.stat :label="__('projects.show.daily')" :value="$money($r['daily'])" :note="trans_choice('projects.show.days', $r['days'], ['count' => $r['days']])" />
                @endif
                @if ($project->isOngoing())
                    <x-ui.stat :label="__('projects.show.monthly')" :value="$r['monthly'] === null ? '—' : $money($r['monthly'])" :note="$r['monthly'] === null ? __('projects.show.noFullMonth') : trans_choice('projects.show.averaged', $r['averaged'], ['count' => $r['averaged']])" />
                    <x-ui.stat :label="__('projects.show.lastYear')" :value="$money(array_sum(array_column($r['months'], 'minor')))" :note="trans_choice('projects.show.monthCount'.($project->isFinished() ? 'Finished' : ''), $shown, ['count' => $shown])" />
                @endif
            </dl>
            <div @class(['mt-6 grid gap-6', 'grid-cols-1 xl:grid-cols-2' => count($sets) > 1, 'grid-cols-1' => count($sets) < 2])>
                @foreach ($sets as $key => $rows)
                    @continue($rows === [])
                    @php($max = max(1, ...array_column($rows, 1)))
                    <x-ui.sheet :title="__('projects.show.'.$key)">
                        <table class="figures w-full text-sm">
                            <thead class="sr-only"><tr><th scope="col">{{ $key === 'months' ? __('projects.show.month') : __('transactions.form.category') }}</th><th scope="col">{{ __('projects.show.amount') }}</th></tr></thead>
                            <tbody class="divide-y divide-rule">
                                @foreach ($rows as [$label, $minor])
                                    <tr>
                                        <th scope="row" class="w-full max-w-0 px-4 py-2 text-left font-normal text-ink">
                                            <span class="block truncate">{{ $label }}</span>
                                            @unless ($masked)<span class="mt-1 block h-1.5 rounded-full bg-paper-2" aria-hidden="true"><span class="block h-full rounded-full bg-accent" style="width: {{ max(0, intdiv($minor * 100, $max)) }}%"></span></span>@endunless
                                        </th>
                                        <td class="py-2 pr-4 pl-2 text-right whitespace-nowrap text-ink">{{ $money($minor) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </x-ui.sheet>
                @endforeach
            </div>
        </section>
    @endforeach

    @if ($recent->isNotEmpty())
        <x-ui.sheet :title="__('projects.show.recent')" id="islemler">
            <x-slot:aside><a href="{{ route('transactions.index', ['proje' => $project->id]) }}" class="text-sm text-accent underline-offset-2 hover:underline">{{ __('projects.show.all') }}</a></x-slot:aside>
            <ul class="divide-y divide-rule">
                @foreach ($recent as $tx)
                    <li class="flex items-center justify-between gap-3 px-4 py-2">
                        <a href="{{ route('transactions.edit', $tx->id) }}" class="min-w-0 text-sm text-ink hover:text-accent">
                            <span class="block truncate">{{ $tx->description ?: $tx->category?->name }}</span>
                            <span class="block text-xs text-ink-3">{{ $tx->date->locale($locale)->translatedFormat('j M Y') }} · {{ $tx->category?->name }}</span>
                        </a>
                        <x-ui.amount :minor="$tx->amount->minor" :currency="$tx->currency" :kind="$tx->type" class="text-sm" />
                    </li>
                @endforeach
            </ul>
        </x-ui.sheet>
    @endif

    <p class="mt-6 max-w-[70ch] text-xs text-ink-3">{{ __('projects.show.scope') }}</p>
</x-layouts.app>

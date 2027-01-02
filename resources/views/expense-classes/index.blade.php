{{--
    Gider sınıfları (ADR 0058): özet kartları ve bütün kategoriler tek formda.
    "Önizle" ve "önerilerle doldur" kaydetmeden aynı sayfayı seçimlerle çizer.
--}}
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $currency, $locale, $masked);
    $d = fn ($date) => $date->locale($locale)->translatedFormat('j M Y');
    $change = fn (array $g) => match (true) {
        $g['change'] === null => $g['minor'] > 0 ? __('expenses.isNew') : null,
        $g['change'] === 0 => __('expenses.same'),
        $g['change'] > 0 => __('expenses.up', ['pct' => $g['change']]),
        default => __('expenses.down', ['pct' => -$g['change']]),
    };
@endphp
<x-layouts.app :title="__('expenses.title')">
    <x-ui.page-header :title="__('expenses.title')" :note="__('expenses.note')">
        <x-slot:action><x-ui.button variant="link" :href="route('categories.index')">{{ __('expenses.back') }}</x-ui.button></x-slot:action>
    </x-ui.page-header>

    @error('classes')<x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>@enderror
    @if ($preview)
        <x-ui.alert tone="info" class="mb-6"><strong>{{ __('expenses.previewTitle') }}.</strong> {{ __('expenses.previewNote') }}</x-ui.alert>
    @endif

    <p class="text-sm text-ink-3">{{ __('expenses.period', ['from' => $d($window['start']), 'to' => $d($window['end'])]) }}</p>
    @if ($now['expense'] === 0)
        <p class="mt-3 text-sm text-ink-2">{{ __('expenses.empty', ['currency' => $currency]) }}</p>
    @else
        <dl class="figures mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($groups as $key => $g)
                <div class="stat-tile rounded-[4px] border border-rule bg-sheet p-4">
                    <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('expenses.groups.'.$key) }}</dt>
                    <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($g['minor']) }}</dd>
                    @unless ($masked)
                        <dd class="mt-0.5 text-xs text-ink-3">{{ __('expenses.ofExpense', ['pct' => $g['share']]) }} · {{ $g['of_income'] === null ? __('expenses.noIncome') : __('expenses.ofIncome', ['pct' => $g['of_income']]) }}</dd>
                        @if ($line = $change($g))<dd class="mt-0.5 text-xs text-ink-3">{{ $line }}</dd>@endif
                    @endunless
                </div>
            @endforeach
        </dl>
    @endif
    @if ($now['principal'] > 0)
        <p class="mt-3 max-w-[70ch] text-sm text-ink-2">{{ __('expenses.principal', ['amount' => $money($now['principal'])]) }}</p>
    @endif

    <form method="POST" action="{{ route('expense-classes.update') }}" class="mt-8">
        @csrf
        <input type="hidden" name="_method" value="PUT">
        <div class="@container"><table class="figures w-full text-sm">
            <caption class="sr-only">{{ __('expenses.caption') }}</caption>
            <thead>
                <tr class="border-b border-ink text-left text-xs text-ink-3">
                    <th scope="col" class="py-2 pr-2 font-medium">{{ __('expenses.category') }}</th>
                    <th scope="col" class="hidden px-2 py-2 text-right font-medium @lg:table-cell">{{ __('expenses.amount') }}</th>
                    <th scope="col" class="w-1/2 py-2 pl-2 font-medium @lg:w-64">{{ __('expenses.classCol') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-rule">
                @foreach ($categories as $category)
                    @php($current = $chosen[$category->id] ?? '')
                    <tr>
                        <th scope="row" class="py-2 pr-2 text-left font-normal text-ink">
                            <span class="break-words">{{ $category->name }}</span>
                            <span class="block text-xs text-ink-3 @lg:hidden">{{ $money($now['categories'][$category->id] ?? 0) }}</span>
                        </th>
                        <td class="hidden px-2 py-2 text-right whitespace-nowrap text-ink-2 @lg:table-cell">{{ $money($now['categories'][$category->id] ?? 0) }}</td>
                        <td class="py-2 pl-2">
                            <select name="classes[{{ $category->id }}]" aria-label="{{ __('expenses.classOf', ['name' => $category->name]) }}"
                                class="block w-full rounded-[3px] border border-rule-strong bg-sheet px-2 py-1.5 text-ink hover:border-ink-3 focus-visible:outline-2 focus-visible:outline-accent">
                                <option value="">{{ __('expenses.classes.unclassified') }}</option>
                                @foreach ($classes as $class)
                                    <option value="{{ $class->value }}" @selected($current === $class->value)>{{ __('expenses.classes.'.$class->value) }}</option>
                                @endforeach
                            </select>
                            @if ($current === '' && $suggestions[$category->id])
                                <p class="mt-0.5 text-xs text-ink-3">{{ __('expenses.suggestion', ['class' => __('expenses.classes.'.$suggestions[$category->id])]) }}</p>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <p class="mt-3 max-w-[70ch] text-xs text-ink-3">{{ __('expenses.rule') }}</p>
        <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-rule pt-4">
            <x-ui.button>{{ __('expenses.save') }}</x-ui.button>
            {{-- Aynı form, kaydetmeyen uca POST eder: düğmenin _method değeri gizli PUT'un yerine geçer. --}}
            <x-ui.button variant="quiet" name="_method" value="POST" :formaction="route('expense-classes.preview')">{{ __('expenses.preview') }}</x-ui.button>
            <x-ui.button variant="link" name="_method" value="POST" :formaction="route('expense-classes.preview', ['oneriler' => 1])">{{ __('expenses.pick') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>

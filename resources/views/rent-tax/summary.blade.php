{{-- Mali müşavir için yazdırılabilir özet (ADR 0092). Beyanname değildir. --}}
@use('App\Domain\Rent\RentTax')
@use('App\Models\RentTaxAnswer')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, $masked);
    $public = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, false);
    ['year' => $year, 'status' => $status, 'estimate' => $estimate, 'answers' => $answers] = $report;
    $known = RentTax::knows($year);
@endphp
<x-layouts.base :title="__('rentTax.summary.title', ['year' => $year])">
    <main id="icerik" class="mx-auto max-w-3xl space-y-8 px-4 py-8 print:max-w-none print:p-0">
        <div class="flex flex-wrap items-center gap-3 print:hidden" x-data="printPage">
            <x-ui.button type="button" x-on:click="print">{{ __('rentTax.summary.print') }}</x-ui.button>
            <x-ui.button variant="link" :href="route('rent-tax.index', ['yil' => $year])">{{ __('rentTax.summary.back') }}</x-ui.button>
            @if ($masked)
                <p class="text-sm text-ink-2">{{ __('rentTax.summary.masked') }}</p>
            @endif
        </div>

        <header class="border-b border-rule pb-4">
            <h1 class="figures font-serif text-2xl font-semibold text-ink">{{ __('rentTax.summary.title', ['year' => $year]) }}</h1>
            <p class="mt-1 text-sm break-words text-ink-2">{{ $name }} · {{ __('rentTax.summary.made', ['date' => $today->locale($locale)->translatedFormat('j F Y')]) }}</p>
            <p class="mt-1 text-sm text-ink-3">{{ __('rentTax.summary.note') }}@if ($year === $today->year) {{ __('rentTax.openYear') }}@endif</p>
        </header>

        <section aria-labelledby="ozet-kira">
            <h2 id="ozet-kira" class="font-serif text-lg font-semibold text-ink">{{ __('rentTax.summary.rents') }}</h2>
            @if ($report['homes'] === [])
                <p class="mt-2 text-sm text-ink-2">{{ __('rentTax.result.empty') }}</p>
            @else
                <table class="figures mt-2 w-full text-sm">
                    <thead><tr class="border-b border-rule text-ink-3">
                        <th scope="col" class="py-2 pr-2 text-left font-medium">{{ __('rentTax.form.name') }}</th>
                        <th scope="col" class="py-2 px-2 text-right font-medium">{{ __('rentTax.summary.total') }}</th>
                        <th scope="col" class="py-2 px-2 text-right font-medium">{{ __('rentTax.form.share_part') }}</th>
                        <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('rentTax.gross') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($report['homes'] as $item)
                            <tr>
                                <th scope="row" class="py-2 pr-2 text-left font-normal break-words text-ink">{{ $item['home']->name }}
                                    <span class="block text-ink-3">{{ __($item['typed'] !== null ? 'rentTax.summary.typed' : 'rentTax.summary.recorded') }}</span>
                                    @if ($item['foreign'])<span class="block text-ink-3">{{ __('rentTax.home.foreign') }}</span>@endif
                                </th>
                                <td class="py-2 px-2 text-right text-ink">{{ $money($item['typed'] ?? $item['recorded']) }}</td>
                                <td class="py-2 px-2 text-right text-ink">{{ $item['home']->share_part }}/{{ $item['home']->share_whole }}</td>
                                <td class="py-2 pl-2 text-right text-ink">{{ $money($item['mine']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="border-t border-rule-strong font-medium text-ink"><th scope="row" colspan="3" class="py-2 text-left">{{ __('rentTax.expenses.total') }}</th><td class="py-2 text-right">{{ $money($report['gross']) }}</td></tr></tfoot>
                </table>
            @endif
        </section>

        @if ($known)
            <section aria-labelledby="ozet-yanit">
                <h2 id="ozet-yanit" class="font-serif text-lg font-semibold text-ink">{{ __('rentTax.summary.answers') }}</h2>
                <dl class="figures mt-2 divide-y divide-rule text-sm">
                    @foreach (RentTaxAnswer::QUESTIONS as $question)
                        <div class="flex justify-between gap-4 py-2"><dt class="text-ink-2">{{ __('rentTax.answers.'.$question, ['year' => $year, 'limit' => $public(RentTax::limit($year))]) }}</dt><dd class="shrink-0 text-ink">{{ $answers === null ? '—' : __('rentTax.answers.'.($answers->{$question} ? 'yes' : 'no')) }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($report['expenses']->isNotEmpty())
            <section aria-labelledby="ozet-gider">
                <h2 id="ozet-gider" class="font-serif text-lg font-semibold text-ink">{{ __('rentTax.expenses.title') }}</h2>
                <table class="figures mt-2 w-full text-sm">
                    <thead><tr class="border-b border-rule text-ink-3">
                        <th scope="col" class="py-2 pr-2 text-left font-medium">{{ __('rentTax.expenses.fields.spent_on') }}</th>
                        <th scope="col" class="py-2 px-2 text-left font-medium">{{ __('rentTax.expenses.fields.kind') }}</th>
                        <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('rentTax.expenses.fields.amount') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($report['expenses'] as $e)
                            <tr>
                                <td class="py-2 pr-2 align-top whitespace-nowrap text-ink-2">{{ $e->spent_on->format('d.m.Y') }}</td>
                                <td class="py-2 px-2 break-words text-ink">{{ __('rentTax.expenses.kinds.'.$e->kind) }}<span class="block text-ink-3">{{ $e->home->name }}@if ($e->note) · {{ $e->note }}@endif</span></td>
                                <td class="py-2 pl-2 text-right align-top text-ink">{{ $money($e->amount_minor) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="border-t border-rule-strong font-medium text-ink"><th scope="row" colspan="2" class="py-2 text-left">{{ __('rentTax.expenses.total') }}</th><td class="py-2 text-right">{{ $money($report['actual']) }}</td></tr></tfoot>
                </table>
            </section>
        @endif

        <section aria-labelledby="ozet-sonuc">
            <h2 id="ozet-sonuc" class="font-serif text-lg font-semibold text-ink">{{ __('rentTax.result.title') }}</h2>
            @if ($status !== 'due')
                <p class="figures mt-2 text-sm text-ink-2">{{ __('rentTax.result.'.$status, ['year' => $year]) }}@if (in_array($status, ['none', 'business', 'other'], true)). {{ __('rentTax.result.'.$status.'Text', $status === 'none' ? ['year' => $year, 'exemption' => $public(RentTax::exemption($year))] : []) }}@endif</p>
            @else
                <p class="figures mt-2 text-sm text-ink-2">{{ $report['exempt'] ? __('rentTax.result.exemption').': '.$public($estimate['exemption']) : __('rentTax.result.noExemption') }}</p>
                @if ($report['real'])
                    <div class="mt-2">@include('rent-tax.partials.compare')</div>
                @else
                    <p class="figures mt-1 text-sm text-ink">{{ __('rentTax.compare.lump') }}: {{ __('rentTax.compare.base') }} {{ $money($estimate['base']) }}, {{ __('rentTax.compare.tax') }} {{ $money($estimate['tax']) }}</p>
                @endif
                <p class="mt-3 text-sm text-ink-3">{{ __('rentTax.result.estimate') }}</p>
            @endif
        </section>
    </main>
</x-layouts.base>

{{--
    Maaş ve vergi dilimi (ADR 0100): yılın aylık neti, dilim değişen aylar, kayıtlar ve ekleme formu.
    Gizlilik modunda tutarlarla birlikte dilim de gizlenir: geçtiği ay maaşı ele verir.
--}}
@use('App\Models\SalaryEntry')
@use('App\View\MoneyFormatter')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, 'TRY', $locale, $masked);
    $percent = fn (int $p) => $locale === 'tr' ? "%$p" : "$p%";
    $monthName = fn (int $m, string $format = 'F') => \Carbon\CarbonImmutable::create($year, $m)->locale($locale)->translatedFormat($format);
    $kind = OldInput::text('kind', SalaryEntry::SALARY);
    $chosen = OldInput::text('month', sprintf('%d-%02d', $year, $entries->isEmpty() ? 1 : $month));
    $previous = null;
    // Brüt ve kesinti sütunları dar tabloda (telefon, yan formlu orta genişlik) gizlenir; ayın altında yazar.
    $wide = 'hidden md:table-cell xl:hidden 2xl:table-cell';
@endphp
<x-layouts.app :title="__('salary.title')">
    <x-ui.page-header :title="__('salary.title')" :note="__('salary.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if (! $known)
                <x-ui.alert tone="info">{{ __('salary.unknownYear', ['year' => $year]) }}</x-ui.alert>
            @elseif ($rows === [])
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('salary.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('salary.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-ui.stat :label="__('salary.thisMonth')" :value="isset($rows[$month]) ? $money($rows[$month]['net']) : '—'" :note="$monthName($month)" />
                    <x-ui.stat :label="__('salary.yearNet', ['year' => $year])" :value="$money(array_sum(array_column($rows, 'net')))" :note="__('salary.yearGross', ['amount' => $money(array_sum(array_column($rows, 'gross')))])" />
                    <x-ui.stat :label="__('salary.yearTax')" :value="$money(array_sum(array_column($rows, 'tax')))" :note="__('salary.yearExempt', ['amount' => $money(array_sum(array_column($rows, 'exempt')))])" />
                </dl>

                <x-ui.sheet :title="__('salary.table', ['year' => $year])">
                    <table class="figures w-full text-xs sm:text-sm">
                        <caption class="sr-only">{{ __('salary.table', ['year' => $year]) }}</caption>
                        <thead>
                            <tr class="border-b border-rule text-left text-xs text-ink-3">
                                <th scope="col" class="py-2 pl-4 font-medium">{{ __('salary.month') }}</th>
                                <th scope="col" class="{{ $wide }} py-2 pl-2 text-right font-medium">{{ __('salary.gross') }}</th>
                                @foreach (['premium', 'taxes'] as $column)
                                    <th scope="col" class="{{ $wide }} py-2 pl-2 text-right font-medium">{{ __('salary.'.$column) }}</th>
                                @endforeach
                                <th scope="col" class="py-2 pl-2 text-right font-medium">{{ __('salary.rate') }}</th>
                                <th scope="col" class="py-2 pr-4 pl-2 text-right font-medium">{{ __('salary.net') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($rows as $m => $row)
                                @php($up = ! $masked && $previous !== null && $row['rate'] > $previous)
                                @php($previous = $row['rate'])
                                <tr @if ($m === $month) aria-current="date" @endif @class(['bg-paper-2' => $m === $month])>
                                    <th scope="row" class="py-2 pl-4 text-left font-medium text-ink">
                                        {{ $monthName($m) }}
                                        <span class="block font-normal text-ink-3 md:hidden xl:block 2xl:hidden">{{ __('salary.yearGross', ['amount' => $money($row['gross'])]) }}<br>{{ __('salary.cuts', ['amount' => $money($row['premium'] + $row['tax'] + $row['stamp'])]) }}</span>
                                    </th>
                                    <td class="{{ $wide }} py-2 pl-2 text-right text-ink-2">{{ $money($row['gross']) }}</td>
                                    @foreach ([$row['premium'], $row['tax'] + $row['stamp']] as $cut)
                                        <td class="{{ $wide }} py-2 pl-2 text-right text-ink-2">{{ $money($cut) }}</td>
                                    @endforeach
                                    <td @class(['py-2 pl-2 text-right', 'font-semibold text-accent' => $up, 'text-ink-2' => ! $up])>{{ $masked ? '•••' : $percent($row['rate']) }}@if ($up)<span class="sr-only"> {{ __('salary.up') }}</span>@endif</td>
                                    <td class="py-2 pr-4 pl-2 text-right font-semibold text-ink">{{ $money($row['net']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.sheet>
                <p class="max-w-prose text-sm text-ink-2">{{ __('salary.rateNote') }}</p>

                @if ($return['needed'])
                    <x-ui.alert tone="info">{{ __($return['extra'] > 0 ? 'salary.returnExtra' : 'salary.return', ['year' => $year + 1, 'extra' => $money($return['extra'])]) }}</x-ui.alert>
                @endif
            @endif

            @if ($linked !== null || $rows !== [])
                @include('salary.link')
            @endif

            @if ($entries->isNotEmpty())
                <x-ui.sheet :title="__('salary.entries')">
                    <ul class="divide-y divide-rule">
                        @foreach ($entries as $e)
                            @php($label = $e->month->locale($locale)->translatedFormat('F Y'))
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3">
                                <div class="min-w-0 flex-1 basis-40">
                                    <p class="figures font-semibold text-ink">{{ $e->kind === SalaryEntry::SALARY && $e->gross_minor === 0 ? __('salary.stopped') : $money($e->gross_minor) }}</p>
                                    <p class="text-sm text-ink-2">{{ __('salary.entry.'.$e->kind, ['month' => $label]) }}@if ($e->new_job) · {{ __('salary.newJob') }}@endif</p>
                                </div>
                                <form method="POST" action="{{ route('salary.destroy', $e->id) }}" x-data="confirmSubmit" data-confirm="{{ __('salary.confirm') }}" x-on:submit="check">
                                    @csrf @method('DELETE')
                                    <x-ui.button variant="link">{{ __('salary.delete') }}<span class="sr-only">: {{ $label }}</span></x-ui.button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.sheet>
            @endif

            <details class="max-w-prose">
                <summary class="w-fit cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('salary.rules.title') }}</summary>
                <div class="mt-3 space-y-3 text-sm text-ink-2">
                    @foreach (__('salary.rules.text') as $text)
                        <p>{{ $text }}</p>
                    @endforeach
                    <p><a href="https://resmigazete.gov.tr/eskiler/2022/01/20220127-5.htm" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2 hover:text-ink">{{ __('salary.rules.source') }}</a></p>
                </div>
            </details>
        </div>

        @if ($known)
            <form method="POST" action="{{ route('salary.store') }}" class="space-y-4 max-xl:max-w-xl" aria-labelledby="maas-ekle">
                @csrf
                <h2 id="maas-ekle" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('salary.form.title') }}</h2>
                <x-ui.select name="kind" :label="__('salary.form.kind')">
                    @foreach (SalaryEntry::KINDS as $k)
                        <option value="{{ $k }}" @selected($kind === $k)>{{ __('salary.form.kinds.'.$k) }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="month" :label="__('salary.form.month')">
                    @foreach (range(1, 12) as $m)
                        @php($value = sprintf('%d-%02d', $year, $m))
                        <option value="{{ $value }}" @selected($chosen === $value)>{{ $monthName($m, 'F Y') }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.field name="gross" :label="__('salary.form.gross')" :hint="__('salary.form.grossHint')" inputmode="decimal" maxlength="20" autocomplete="off" required />
                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="checkbox" name="new_job" value="1" class="mt-0.5 size-4 accent-accent" aria-describedby="yeni-is-ipucu" @checked(old('new_job') === '1')>
                    <span>{{ __('salary.form.newJob') }}<span id="yeni-is-ipucu" class="mt-1 block text-xs text-ink-3">{{ __('salary.form.newJobHint') }}</span></span>
                </label>
                <x-ui.button>{{ __('salary.form.save') }}</x-ui.button>
                <p class="text-xs text-ink-3">{{ __('salary.form.replaces') }}</p>
            </form>
        @endif
    </div>
</x-layouts.app>

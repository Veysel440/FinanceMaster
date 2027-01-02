{{-- Kira beyanı hazırlığı (ADR 0091): evler, sonuç, istisna soruları; yanda ev formu ve kurallar. Beyanname göndermez. --}}
@use('App\Domain\Money\IntegerMath')
@use('App\Domain\Rent\RentTax')
@use('App\Models\RentTaxAnswer')
@use('App\View\MoneyFormatter')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, $masked);
    // Yasal tutarlar kişisel değildir, gizlenmez.
    $public = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, false);
    ['year' => $year, 'status' => $status, 'estimate' => $estimate, 'answers' => $answers] = $report;
    // Vergisi az çıkan yöntem öne alınır; eşitse belge istemeyen götürü gider.
    $lump = $estimate;
    $isReal = $report['real'] !== null && $report['real']['tax'] < $estimate['tax'];
    $estimate = $isReal ? $report['real'] : $estimate;
    $next = $year + 1;
    $source = OldInput::text('source', $editing?->source());
@endphp
<x-layouts.app :title="__('rentTax.title')">
    <x-ui.page-header :title="__('rentTax.title')" :note="__('rentTax.note')" />

    @if (count($years) > 1)
        <nav aria-label="{{ __('rentTax.year') }}" class="mb-6 flex flex-wrap gap-3 text-sm">
            @foreach ($years as $y)
                <a href="{{ route('rent-tax.index', ['yil' => $y]) }}" @if ($y === $year) aria-current="page" @endif @class(['figures rounded-[3px] border px-3 py-1.5', 'border-accent font-medium text-ink' => $y === $year, 'border-rule text-ink-2 hover:text-ink' => $y !== $year])>{{ $y }}</a>
            @endforeach
        </nav>
    @endif

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($report['homes'] === [])
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('rentTax.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('rentTax.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <x-ui.sheet id="sonuc" :title="__('rentTax.result.title')">
                    <div class="p-4">
                        @if ($status === 'due')
                            <p class="text-sm text-ink-2">{{ __('rentTax.result.due') }}</p>
                            <p class="figures font-serif text-2xl font-semibold break-words text-ink">{{ $money($estimate['tax']) }}</p>
                            <p class="figures mt-1 text-sm text-ink-2">{{ __('rentTax.result.dueText', ['next' => $next]) }}</p>
                            <dl class="figures mt-4 divide-y divide-rule border-y border-rule text-sm">
                                @foreach ([
                                    [__('rentTax.result.gross'), $money($report['gross'])],
                                    ...($report['exempt'] ? [[__('rentTax.result.exemption'), '−'.$public($estimate['exemption'])]] : []),
                                    [$isReal ? __('rentTax.result.realExpense') : __('rentTax.result.expense', ['percent' => RentTax::LUMP_PERCENT]), '−'.$money($estimate['expense'])],
                                    [__('rentTax.result.base'), $money($estimate['base'])],
                                    [__('rentTax.result.tax'), $money($estimate['tax'])],
                                    [__('rentTax.result.first', ['next' => $next]), $money($estimate['first'])],
                                    [__('rentTax.result.second', ['next' => $next]), $money($estimate['second'])],
                                    ...($estimate['stamp'] === null ? [] : [[__('rentTax.result.stamp'), $public($estimate['stamp'])]]),
                                ] as [$label, $value])
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-2">{{ $label }}</dt><dd class="text-ink">{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                            <div class="mt-4">
                                <h3 class="text-sm font-medium text-ink">{{ __('rentTax.compare.title') }}</h3>
                                @if ($report['real'])
                                    @include('rent-tax.partials.compare')
                                    <p class="figures mt-2 text-sm text-ink-2">{{ $report['real']['tax'] === $lump['tax'] ? __('rentTax.compare.same') : __($isReal ? 'rentTax.compare.realWins' : 'rentTax.compare.lumpWins', ['amount' => $money(abs($lump['tax'] - $report['real']['tax']))]) }}</p>
                                @endif
                                <p class="figures mt-1 text-sm text-ink-3">{{ __('rentTax.compare.threshold', ['amount' => $money(IntegerMath::mulDiv($report['gross'], RentTax::LUMP_PERCENT, 100)), 'percent' => RentTax::LUMP_PERCENT]) }} {{ __('rentTax.compare.lock') }}</p>
                            </div>
                            @unless ($report['exempt'])
                                <p class="mt-3 text-sm text-ink-2">{{ __('rentTax.result.noExemption') }}</p>
                            @endunless
                            @if ($estimate['stamp'] === null)
                                <p class="figures mt-3 text-sm text-ink-2">{{ __('rentTax.result.stampLater', ['next' => $next]) }}</p>
                            @endif
                            <p class="mt-3 text-sm text-ink-3">{{ __('rentTax.result.estimate') }}</p>
                        @else
                            <p class="text-sm text-ink-2">{{ __('rentTax.gross') }}</p>
                            <p class="figures font-serif text-2xl font-semibold break-words text-ink">{{ $money($report['gross']) }}</p>
                            @if (in_array($status, ['none', 'business', 'other'], true))
                                <p class="mt-3 font-medium text-ink">{{ __('rentTax.result.'.$status) }}</p>
                                <p class="figures mt-1 text-sm text-ink-2">{{ __('rentTax.result.'.$status.'Text', $status === 'none' ? ['year' => $year, 'exemption' => $public(RentTax::exemption($year))] : []) }}</p>
                            @else
                                <p class="figures mt-3 text-sm text-ink-2">{{ __('rentTax.result.'.$status, ['year' => $year]) }}</p>
                            @endif
                        @endif
                        @if ($year === $today->year)
                            <p class="mt-3 text-sm text-ink-3">{{ __('rentTax.openYear') }}</p>
                        @endif
                        <p class="mt-3"><x-ui.button variant="link" :href="route('rent-tax.summary', ['yil' => $year])">{{ __('rentTax.summary.open') }}</x-ui.button></p>
                    </div>
                </x-ui.sheet>

                <section aria-labelledby="evler-baslik">
                    <h2 id="evler-baslik" class="figures font-serif text-lg font-semibold text-ink">{{ __('rentTax.yearHeading', ['year' => $year]) }}</h2>
                    <ul class="mt-3 space-y-4">
                        @foreach ($report['homes'] as $item)
                            @include('rent-tax.partials.home')
                        @endforeach
                    </ul>
                </section>

                @include('rent-tax.partials.expenses')

                @if (RentTax::knows($year))
                    <x-ui.sheet id="sorular" :title="__('rentTax.answers.title')">
                        <form method="POST" action="{{ route('rent-tax.answers') }}" class="space-y-4 p-4">
                            @csrf @method('PUT')
                            <input type="hidden" name="year" value="{{ $year }}">
                            <p class="text-sm text-ink-2">{{ __('rentTax.answers.note') }}</p>
                            @foreach (RentTaxAnswer::QUESTIONS as $question)
                                @php $value = OldInput::text($question, $answers === null ? '' : (int) $answers->{$question}); @endphp
                                <x-ui.select :name="$question" :label="__('rentTax.answers.'.$question, ['year' => $year, 'limit' => $public(RentTax::limit($year))])" :hint="__('rentTax.answers.'.$question.'Hint')" required>
                                    <option value="">{{ __('rentTax.answers.choose') }}</option>
                                    <option value="0" @selected($value === '0')>{{ __('rentTax.answers.no') }}</option>
                                    <option value="1" @selected($value === '1')>{{ __('rentTax.answers.yes') }}</option>
                                </x-ui.select>
                            @endforeach
                            <x-ui.button>{{ __('rentTax.answers.save') }}</x-ui.button>
                        </form>
                    </x-ui.sheet>
                @endif
            @endif
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ $editing ? route('rent-tax.homes.update', $editing->id) : route('rent-tax.homes.store') }}" class="space-y-4" aria-labelledby="ev-baslik">
                @csrf
                @if ($editing)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <input type="hidden" name="year" value="{{ $year }}">
                <h2 id="ev-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __($editing ? 'rentTax.form.titleEdit' : 'rentTax.form.titleNew') }}</h2>
                <x-ui.field name="name" :label="__('rentTax.form.name')" :hint="__('rentTax.form.nameHint')" :value="$editing?->name" maxlength="80" required :autofocus="$editing !== null" />
                <x-ui.select name="source" :label="__('rentTax.form.source')" :hint="__('rentTax.form.sourceHint')">
                    <option value="">{{ __('rentTax.form.sourceNone') }}</option>
                    @if ($sources['rules']->isNotEmpty())
                        <optgroup label="{{ __('rentTax.form.rules') }}">
                            @foreach ($sources['rules'] as $rule)
                                <option value="rule:{{ $rule->id }}" @selected($source === 'rule:'.$rule->id)>{{ $rule->description ?: ($rule->category->name ?? '—') }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    <optgroup label="{{ __('rentTax.form.categories') }}">
                        @foreach ($sources['categories'] as $category)
                            <option value="category:{{ $category->id }}" @selected($source === 'category:'.$category->id)>{{ $category->name }}</option>
                        @endforeach
                    </optgroup>
                </x-ui.select>
                <div role="group" aria-describedby="pay-ipucu">
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.field name="share_part" type="number" :label="__('rentTax.form.share_part')" :value="$editing->share_part ?? 1" min="1" max="10000" required />
                        <x-ui.field name="share_whole" type="number" :label="__('rentTax.form.share_whole')" :value="$editing->share_whole ?? 1" min="1" max="10000" required />
                    </div>
                    <p id="pay-ipucu" class="mt-1 text-xs text-ink-3">{{ __('rentTax.form.shareHint') }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ __($editing ? 'rentTax.form.save' : 'rentTax.form.add') }}</x-ui.button>
                    @if ($editing)
                        <x-ui.button variant="link" :href="route('rent-tax.index', ['yil' => $year])">{{ __('rentTax.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('rentTax.rules.title') }}</h2>
                @foreach (['exemption', 'timing', 'lump', 'real', 'late', 'scope', 'advice'] as $key)
                    <p>{{ __('rentTax.rules.'.$key) }}</p>
                @endforeach
                @foreach (['guide' => 'https://www.gib.gov.tr/vergi-konulari/1_bireysel/9_kira_geliri/9', 'law' => 'https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=193&MevzuatTur=1&MevzuatTertip=4'] as $key => $url)
                    <p><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('rentTax.rules.'.$key) }}</a></p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

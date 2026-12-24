{{--
    İçe aktarma: dosya formu (sütun eşlemesiyle), sunucudaki taslağın
    önizlemesi (açıklama öbeklerinin kategorileri + satırlar) ve kayıtlı
    şablonlar. Kaydet formu tutar göndermez; yalnızca belirteç, tersine
    çevrilen satırlar ve kategoriler.
--}}
@use('App\Services\Import\ImportGroups')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $d = $draft;
    $selected = old('account_id', $d['account_id'] ?? null);
    $map = $d['mapping'] ?? null;
    $columns = ['date_column' => 'import.mapping.date', 'description_column' => 'import.mapping.description', 'amount_column' => 'import.mapping.amount', 'debit_column' => 'import.mapping.debit', 'credit_column' => 'import.mapping.credit'];
    $flipped = array_map('intval', (array) old('flip', []));
    $money = function (?string $amount, string $type) use ($d, $locale, $masked) {
        if ($amount === null) {
            return '';
        }
        $minor = \App\Domain\Money\Money::parseMinor($amount);

        return ($type === 'income' ? '+' : '−').MoneyFormatter::format($minor, $d['currency'], $locale, $masked);
    };
    if ($d) {
        $errorCount = count(array_filter($d['rows'], fn ($r) => $r['error'] !== null));
        $dupCount = count(array_filter($d['rows'], fn ($r) => $r['error'] === null && $r['duplicate'] && ($r['recurring'] ?? null) === null));
        $uncertainCount = count(array_filter($d['rows'], fn ($r) => $r['error'] === null && ($r['uncertain'] ?? false) && ($r['recurring'] ?? null) === null));
        $recurringCount = count(array_filter($d['rows'], fn ($r) => ($r['recurring'] ?? null) !== null));
        $catName = $categories->pluck('name', 'id');
    }
@endphp
<x-layouts.app :title="__('import.title')">
    <x-ui.page-header :title="__('import.title')" :note="__('import.note')" />

    @error('form')<x-ui.alert class="mb-6">{{ $message }}</x-ui.alert>@enderror

    <x-ui.sheet :title="__('import.upload.title')">
        <form method="POST" action="{{ route('import.preview') }}" enctype="multipart/form-data" class="space-y-4 p-4">
            @csrf
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.select name="account_id" bag="upload" :label="__('import.upload.account')" required>
                    @foreach ($accounts as $a)
                        <option value="{{ $a->id }}" @selected((int) $selected === $a->id)>{{ $a->name }} ({{ $a->currency }})</option>
                    @endforeach
                </x-ui.select>
                <div>
                    <label for="ice-dosya" class="block text-sm font-medium text-ink-2">{{ __('import.upload.file') }}</label>
                    <input id="ice-dosya" type="file" name="file" required accept=".csv,.txt,.tsv,.xlsx,.pdf,text/csv,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        aria-describedby="ice-dosya-ipucu" class="mt-1 block w-full text-sm text-ink-2 file:mr-3 file:rounded-[3px] file:border file:border-rule-strong file:bg-sheet file:px-3 file:py-1.5 file:text-ink">
                    <p id="ice-dosya-ipucu" class="mt-1 text-xs text-ink-3">{{ __('import.upload.fileHint') }}</p>
                    @unless (app(\App\Support\ProcessSupport::class)->available())<p class="mt-1 text-xs text-accent">{{ __('web.import.noPdf') }}</p>@endunless
                    @if ($errors->upload->has('file'))<p class="mt-1 text-sm text-danger" role="alert">{{ $errors->upload->first('file') }}</p>@endif
                </div>
            </div>

            @if ($map && $d['source'] !== 'pdf')
                <fieldset class="rounded-[4px] border border-rule p-3">
                    <legend class="px-1 text-sm font-medium text-ink">{{ __('import.mapping.title') }}</legend>
                    <input type="hidden" name="eslesme" value="1">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($columns as $key => $label)
                            <x-ui.select :name="$key" bag="upload" :label="__($label)">
                                <option value="">{{ __('import.mapping.none') }}</option>
                                @foreach ($d['headers'] as $i => $h)
                                    <option value="{{ $i }}" @selected($map[$key] === $i)>{{ $h !== '' ? $h : '#'.($i + 1) }}</option>
                                @endforeach
                            </x-ui.select>
                        @endforeach
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-sm text-ink-2">
                        <input type="hidden" name="invert" value="0">
                        <input type="checkbox" name="invert" value="1" class="size-4 accent-[var(--color-accent)]" @checked($map['invert'])>
                        {{ __('import.mapping.invert') }}
                    </label>
                    <p class="mt-2 text-xs text-ink-3">{{ __('web.import.remapHint') }}</p>
                </fieldset>
            @endif

            <x-ui.button type="submit">{{ $map ? __('web.import.remap') : __('import.upload.preview') }}</x-ui.button>
        </form>
    </x-ui.sheet>

    @if ($d)
        <section id="onizleme" aria-labelledby="onizleme-baslik" class="mt-8 scroll-mt-20">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="onizleme-baslik" class="font-serif text-xl font-semibold text-ink">{{ __('import.rows.title') }}</h2>
                <p class="text-sm text-ink-2">{{ __('web.import.previewFor', ['account' => $d['account_name'], 'count' => count($d['rows'])]) }}</p>
            </div>

            <div class="mt-3 space-y-1 text-sm text-ink-2">
                <p>{{ __('import.mapping.source.'.$d['template']['source'], ['name' => $d['template']['name']]) }}</p>
                @if ($d['date_format'])<p class="text-xs text-ink-3">{{ __('import.mapping.dateFormat', ['format' => $d['date_format']]) }}</p>@endif
                @if ($d['truncated'])<p class="text-danger">{{ __('import.mapping.truncated', ['max' => \App\Services\Import\StatementParser::MAX_ROWS]) }}</p>@endif
                @if ($errorCount > 0)<p>{{ trans_choice('web.import.errorRows', $errorCount, ['count' => $errorCount]) }}</p>@endif
                @if ($uncertainCount > 0)<p class="text-danger">{{ trans_choice('web.import.uncertainRows', $uncertainCount, ['count' => $uncertainCount]) }}</p>@endif
                @if ($recurringCount > 0)<p class="text-danger">{{ trans_choice('web.import.recurringRows', $recurringCount, ['count' => $recurringCount]) }}</p>@endif
                @if ($dupCount > 0)<p>{{ trans_choice('web.import.duplicateRows', $dupCount, ['count' => $dupCount]) }}</p>@endif
                @if ($st = $d['statement'])
                    <p>
                        @if ($st['difference'] === null) {{ __('import.statement.unknown') }}
                        @elseif (\App\Domain\Money\Money::parseMinor($st['difference']) === 0) {{ __('import.statement.matched') }}
                        @else <span class="text-danger">{{ __('import.statement.difference', ['amount' => MoneyFormatter::format(abs(\App\Domain\Money\Money::parseMinor($st['difference'])), $d['currency'], $locale, $masked)]) }}</span>
                        @endif
                    </p>
                @endif
            </div>

            <form method="POST" action="{{ route('import.commit') }}" class="mt-5 space-y-6">
                @csrf
                <input type="hidden" name="token" value="{{ $d['token'] }}">

                @if ($groups !== [])
                    <x-ui.sheet :title="__('web.import.groupsTitle')">
                        <p class="px-4 pt-3 text-xs text-ink-3">{{ __('web.import.groupsNote') }}</p>
                        <ul class="divide-y divide-rule">
                            @foreach ($groups as $g)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2 text-sm">
                                    <span class="min-w-0 flex-1 truncate text-ink">{{ $g['label'] !== '' ? $g['label'] : __('import.rows.noDescription') }}</span>
                                    <span class="text-xs text-ink-3">{{ trans_choice('web.import.groupRows', $g['count'], ['count' => $g['count']]) }}</span>
                                    <label class="sr-only" for="obek-{{ $g['key'] }}">{{ __('import.rows.category') }}: {{ $g['label'] }}</label>
                                    <select id="obek-{{ $g['key'] }}" name="group[{{ $g['key'] }}]" class="w-52 rounded-[3px] border border-rule-strong bg-sheet px-2 py-1 text-sm text-ink">
                                        <option value="">{{ __('web.import.categoryNone') }}</option>
                                        @foreach ($categories as $c)
                                            <option value="{{ $c->id }}" @selected((int) old('group.'.$g['key'], $g['category_id']) === $c->id)>{{ $c->name }}</option>
                                        @endforeach
                                    </select>
                                </li>
                            @endforeach
                        </ul>
                    </x-ui.sheet>
                @endif

                <div class="max-w-sm">
                    <x-ui.select name="default_category" :label="__('import.rows.defaultCategory')">
                        <option value="">{{ __('web.import.categoryNone') }}</option>
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected((int) old('default_category') === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </x-ui.select>
                </div>

                <div class="overflow-x-auto rounded-[4px] border border-rule bg-sheet">
                    <table class="figures w-full text-sm">
                        <thead>
                            <tr class="border-b border-rule text-left text-xs text-ink-3">
                                <th scope="col" class="px-3 py-2 font-medium">{{ __('import.rows.include') }}</th>
                                <th scope="col" class="px-2 py-2 font-medium">{{ __('import.rows.date') }}</th>
                                <th scope="col" class="px-2 py-2 font-medium">{{ __('import.rows.description') }}</th>
                                <th scope="col" class="px-2 py-2 font-medium">{{ __('import.rows.category') }}</th>
                                <th scope="col" class="px-3 py-2 text-right font-medium">{{ __('import.rows.amount') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($d['rows'] as $r)
                                @php
                                    $byDefault = ImportGroups::includedByDefault($r);
                                    $reason = $r['duplicate_reason'] ?? null;
                                @endphp
                                <tr @class(['text-ink-3' => $r['error'] !== null || ! $byDefault])>
                                    <td class="px-3 py-1.5">
                                        @if ($r['recurring'] ?? null)
                                            <label class="sr-only" for="duzenli-{{ $r['line'] }}">{{ __('web.import.recurring.choose') }}: {{ $r['description'] }}</label>
                                            <select id="duzenli-{{ $r['line'] }}" name="recurring[{{ $r['line'] }}]" required class="w-44 rounded-[3px] border border-rule-strong bg-sheet px-2 py-1 text-xs text-ink">
                                                <option value="">{{ __('web.import.recurring.choose') }}</option>
                                                @foreach (['correct', 'add', 'skip'] as $choice)
                                                    <option value="{{ $choice }}" @selected(old('recurring.'.$r['line']) === $choice)>{{ __('web.import.recurring.'.$choice) }}</option>
                                                @endforeach
                                            </select>
                                        @elseif ($r['error'] === null)
                                            <label class="flex items-center gap-1.5 text-xs">
                                                <input type="checkbox" name="flip[]" value="{{ $r['line'] }}" class="size-4 accent-[var(--color-accent)]" @checked(in_array($r['line'], $flipped, true))>
                                                {{ $byDefault ? __('web.import.skip') : __('web.import.includeAnyway') }}
                                            </label>
                                        @else
                                            <span class="text-xs text-danger">{{ __('import.rows.error.'.$r['error']) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-2 py-1.5 whitespace-nowrap">{{ $r['date'] ? \Carbon\CarbonImmutable::parse($r['date'])->locale($locale)->translatedFormat('j M Y') : '' }}</td>
                                    <td class="max-w-80 px-2 py-1.5">
                                        <span class="block truncate text-ink">{{ $r['description'] ?? __('import.rows.noDescription') }}</span>
                                        @if ($rec = $r['recurring'] ?? null)
                                            <span class="block text-xs font-medium text-accent">{{ __('web.import.recurring.found', ['description' => $rec['description'] ?? __('import.rows.noDescription'), 'date' => \Carbon\CarbonImmutable::parse($rec['date'])->locale($locale)->translatedFormat('j M Y'), 'amount' => MoneyFormatter::format(\App\Domain\Money\Money::parseMinor($rec['amount']), $d['currency'], $locale, $masked)]) }}</span>
                                        @elseif ($r['uncertain'] ?? false)
                                            <span class="block text-xs font-medium text-danger">{{ __('import.rows.uncertain') }}</span>
                                        @endif
                                        @if ($exp = $r['expected'] ?? null)
                                            <label class="flex items-center gap-1.5 text-xs font-medium text-accent">
                                                <input type="hidden" name="link[{{ $r['line'] }}]" value="0">
                                                <input type="checkbox" name="link[{{ $r['line'] }}]" value="1" class="size-4 accent-[var(--color-accent)]" @checked(old('link.'.$r['line'], '1') !== '0')>
                                                {{ __('web.recurring.settles', ['name' => $exp['description'] ?? __('import.rows.noDescription'), 'date' => \Carbon\CarbonImmutable::parse($exp['date'])->locale($locale)->translatedFormat('j M')]) }}
                                            </label>
                                        @endif
                                        @if ($r['duplicate'] && ! ($r['recurring'] ?? null))
                                            <span class="text-xs text-accent">{{ match ($reason) { 'installment' => __('import.rows.installmentDuplicate'), 'sms' => __('import.rows.smsDuplicate'), 'transfer' => __('import.rows.transferDuplicate'), 'recurring' => __('import.rows.recurringDuplicate'), default => __('import.rows.duplicate') } }}</span>
                                        @endif
                                        @if ($r['installment'])<span class="text-xs text-ink-3">{{ __('import.rows.installment', $r['installment']) }}</span>@endif
                                        @if ($r['rule'] && $r['original_description'])<span class="block text-xs text-ink-3">{{ __('import.rows.ruleHint', ['original' => $r['original_description']]) }}</span>@endif
                                    </td>
                                    <td class="px-2 py-1.5 text-xs text-ink-2">{{ $r['category_id'] !== null ? ($catName[$r['category_id']] ?? '') : '' }}@if ($projectName = $projectNames[$r['project_id'] ?? 0] ?? null)<span class="block text-ink-3">{{ __('projects.transaction.filtered') }} {{ $projectName }}</span>@endif</td>
                                    <td @class(['px-3 py-1.5 text-right whitespace-nowrap', 'text-income' => $r['type'] === 'income'])>{{ $money($r['amount'], (string) $r['type']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="submit">{{ __('import.summary.import') }}</x-ui.button>
                    <p class="text-xs text-ink-3">{{ __('import.mapping.remember') }}</p>
                </div>
            </form>
            <form method="POST" action="{{ route('import.discard') }}" class="mt-3">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="quiet">{{ __('web.import.discard') }}</x-ui.button>
            </form>
        </section>
    @endif

    <x-ui.sheet :title="__('import.templates.title')" id="sablonlar" class="mt-10">
        <p class="px-4 pt-3 text-xs text-ink-3">{{ __('import.templates.note') }}</p>
        @if ($templates->isEmpty())
            <p class="p-4 text-sm text-ink-3">{{ __('import.templates.empty') }}</p>
        @else
            <ul class="divide-y divide-rule">
                @foreach ($templates as $t)
                    <li class="flex items-center gap-3 px-4 py-2 text-sm">
                        <span class="min-w-0 flex-1 truncate text-ink">{{ $t->name }}</span>
                        <span class="text-xs text-ink-3">{{ trans_choice('import.templates.uses', (int) $t->uses, ['count' => (int) $t->uses]) }}</span>
                        <form method="POST" action="{{ route('import.templates.destroy', $t->id) }}" x-data="confirmSubmit" data-confirm="{{ __('import.templates.confirmDelete', ['name' => $t->name]) }}" x-on:submit="check">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="danger" aria-label="{{ __('import.templates.deleteItem', ['name' => $t->name]) }}">{{ __('import.templates.delete') }}</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.sheet>
</x-layouts.app>

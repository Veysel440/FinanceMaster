{{-- Halka arz ve vergi rehberi (ADR 0098): sabit metin, kaynaklı. Tavsiye içermez. --}}
@use('App\Domain\Rent\RentTax')
@use('App\View\MoneyFormatter')
@php
    $locale = app()->getLocale();
    $public = fn (int $minor) => MoneyFormatter::format($minor, 'TRY', $locale, false);
    $links = [
        'ipo' => ['https://www.kap.org.tr' => 'kap', 'https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6362&MevzuatTur=1&MevzuatTertip=5' => 'law', 'https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=18510&MevzuatTur=9&MevzuatTertip=5' => 'rules'],
        'tax' => ['https://cdn.gib.gov.tr/api/gibportal-file/file/getFile?objectKey=DUYURU%2FUNIVERSAL%2F2026%2F2026_Gecici67.pdf' => 'gib'],
    ];
@endphp
<x-layouts.app :title="__('stocks.guide.title')">
    @include('stocks.partials.nav')
    <x-ui.page-header :title="__('stocks.guide.title')" :note="__('stocks.guide.note')" />

    <div class="max-w-prose space-y-10">
        @foreach ($links as $part => $sources)
            <section aria-labelledby="{{ $part }}-baslik">
                <h2 id="{{ $part }}-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('stocks.guide.'.$part.'.title') }}</h2>
                <dl class="divide-y divide-rule">
                    @foreach (__('stocks.guide.'.$part.'.items') as $item)
                        <div class="py-4">
                            <dt class="font-semibold text-ink">{{ $item['name'] }}</dt>
                            <dd class="mt-1 text-ink-2">{{ $item['text'] }}</dd>
                        </div>
                    @endforeach
                    @if ($part === 'tax')
                        <div class="py-4">
                            <dt class="font-semibold text-ink">{{ __('stocks.guide.limit.title') }}</dt>
                            <dd class="mt-1 text-ink-2">{{ __('stocks.guide.limit.text') }}</dd>
                            @foreach (RentTax::years() as $year)
                                @php($limit = RentTax::secondBracket($year))
                                <dd class="figures mt-1.5 border-l-2 border-rule-strong pl-3 text-sm text-ink-2">{{ __('stocks.guide.limit.year', ['year' => $year, 'limit' => $public($limit), 'gross' => $public($limit * 2)]) }}</dd>
                            @endforeach
                        </div>
                    @endif
                </dl>
                @if ($part === 'ipo')
                    <p class="text-sm"><a href="{{ route('stocks.days') }}" class="text-accent underline underline-offset-2">{{ __('stocks.guide.addDay') }}</a></p>
                @endif
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    @foreach ($sources as $href => $label)
                        <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('stocks.guide.links.'.$label) }}</a>
                    @endforeach
                </p>
            </section>
        @endforeach
        <p class="text-sm text-ink-2">{{ __('stocks.guide.checked') }}</p>
    </div>
</x-layouts.app>

{{--
    Finansal sağlığım (ADR 0061): puan, bileşenler, değişim, öneriler ve kayıtlı
    geçmiş. Hesaplanamayan bileşen sıfır değil "veri yok" görünür. Gizlilik
    modunda puanlar ve oranlar da gizlenir.
--}}
@use('App\Http\Controllers\Web\FinancialHealthController')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $money = fn (int $m) => MoneyFormatter::format($m, $h['currency'], $locale, $masked);
    $show = fn (?int $n) => $n === null ? __('health.noData') : ($masked ? '•••' : (string) $n);
    $detail = function (string $key, array $f) use ($money, $masked) {
        if ($f === []) {
            return null;
        }
        $values = ['percent' => $f['percent'] ?? 0, 'months' => $f['months'] ?? 0, 'days' => $f['days'] ?? 0, 'kept' => $f['kept'] ?? 0, 'on_time' => $f['on_time'] ?? 0, 'total' => $f['total'] ?? 0];
        $values = $masked ? array_map(fn () => '•••', $values) : $values;
        foreach (['income', 'out', 'payments', 'fund', 'left'] as $name) {
            $values[$name] = $money($f[$name] ?? 0);
        }

        return __('health.component.'.$key.'.detail', $values);
    };
@endphp
<x-layouts.app :title="__('health.title')">
    <x-ui.page-header :title="__('health.title')" :note="__('health.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-8">
            <section aria-labelledby="puan-baslik" class="rounded-[4px] border border-rule bg-sheet p-5">
                <h2 id="puan-baslik" class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('health.score') }}</h2>
                @if ($h['score'] === null)
                    <p class="mt-1 font-serif text-2xl font-semibold text-ink">{{ __('health.insufficient') }}</p>
                    <p class="mt-1 max-w-[60ch] text-sm text-ink-2">{{ __('health.insufficientHint') }}</p>
                @else
                    <p class="figures mt-1 font-serif text-[3.25rem] leading-none font-semibold text-ink">{{ $show($h['score']) }}<span class="text-xl text-ink-3"> / 100</span></p>
                    @unless ($masked)
                        <div class="mt-3 h-2 rounded-full bg-paper-2" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $h['score'] }}" aria-label="{{ __('health.score') }}"><span class="block h-full rounded-full bg-accent" style="width: {{ $h['score'] }}%"></span></div>
                    @endunless
                    <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm text-ink-2">
                        @foreach ($changes as $months => $change)
                            <li>{{ $change === null ? __('health.changeUnknown', ['months' => $months]) : ($masked ? __('health.changeMasked', ['months' => $months]) : __($change > 0 ? 'health.changeUp' : ($change < 0 ? 'health.changeDown' : 'health.changeSame'), ['months' => $months, 'points' => abs($change)])) }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-xs text-ink-3">{{ __('health.coverage', ['percent' => $h['coverage']]) }} {{ trans_choice('health.window', $h['months'], ['count' => $h['months']]) }}@if ($h['irregular']) {{ __('health.irregular') }}@endif</p>
            </section>

            <x-ui.sheet :title="__('health.components')" id="bilesenler">
                <ul class="divide-y divide-rule">
                    @foreach ($h['components'] as $key => $c)
                        <li class="p-4 text-sm">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="font-medium text-ink">{{ __('health.component.'.$key.'.name') }}</span>
                                <span @class(['figures whitespace-nowrap', 'text-ink' => $c['score'] !== null, 'text-ink-3' => $c['score'] === null])>{{ $show($c['score']) }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-paper-2" aria-hidden="true">@if ($c['score'] !== null && ! $masked)<span @class(['block h-full rounded-full', 'bg-danger' => in_array($key, $h['risks'], true), 'bg-accent' => ! in_array($key, $h['risks'], true)]) style="width: {{ max($c['score'], 1) }}%"></span>@endif</div>
                            <p class="mt-1.5 text-ink-2">{{ $c['score'] === null ? __('health.reason.'.$c['reason']) : $detail($key, $c['figures']) }}</p>
                            <p class="mt-0.5 text-xs text-ink-3">{{ __('health.component.'.$key.'.about') }} {{ __('health.weight', ['weight' => $c['weight']]) }}</p>
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>

            <x-ui.sheet :title="__('health.history.title')" id="gecmis">
                @if ($history->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('health.history.empty') }}</p>
                @else
                    <ul class="space-y-1.5 p-4 text-sm">
                        @foreach ($history as $snapshot)
                            <li class="grid grid-cols-[5rem_minmax(0,1fr)_auto] items-center gap-3">
                                <span class="text-xs text-ink-3">{{ $snapshot->month->locale($locale)->translatedFormat('M Y') }}</span>
                                <span class="h-1.5 rounded-full bg-paper-2" aria-hidden="true">@if ($snapshot->score !== null && ! $masked)<span class="block h-full rounded-full bg-accent" style="width: {{ $snapshot->score }}%"></span>@endif</span>
                                <span class="figures text-ink-2">{{ $show($snapshot->score) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>
        </div>

        <aside class="space-y-6 text-sm">
            @if ($h['suggestions'] !== [])
                <section aria-labelledby="oneri-baslik">
                    <h2 id="oneri-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('health.suggestions') }}</h2>
                    <ol class="mt-2 list-decimal space-y-3 pl-5 text-ink-2">
                        @foreach ($h['suggestions'] as $key)
                            <li>{{ __('health.component.'.$key.'.suggestion') }} <a href="{{ route(FinancialHealthController::LINKS[$key]) }}" class="font-medium text-accent underline underline-offset-2">{{ __('health.component.'.$key.'.link') }}</a></li>
                        @endforeach
                    </ol>
                </section>
            @endif
            @foreach (['strengths', 'risks'] as $group)
                @if ($h[$group] !== [])
                    <section aria-labelledby="{{ $group }}-baslik">
                        <h2 id="{{ $group }}-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('health.'.$group) }}</h2>
                        <ul class="mt-2 space-y-1 text-ink-2">
                            @foreach ($h[$group] as $key)<li>{{ $masked ? '•••' : __('health.component.'.$key.'.name') }}</li>@endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
            <details>
                <summary class="cursor-pointer font-serif text-lg font-semibold text-ink">{{ __('plan.method.title') }}</summary>
                @foreach (__('health.method') as $paragraph)
                    <p class="mt-2 text-ink-2">{{ $paragraph }}</p>
                @endforeach
            </details>
        </aside>
    </div>
</x-layouts.app>

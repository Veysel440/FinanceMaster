{{--
    Senaryo sayfası (ADR 0035): sonuç cümlesi, planla karşılaştırma, iki çizgili
    grafik ve aylık tablo, değişiklik listesi (her birinin etkisi ve sınırları)
    ve ekleme/düzeltme formu. Gizlilik modunda grafik ve tutarlar gösterilmez.
--}}
@use('App\Http\Controllers\Web\ScenarioController')
@use('App\Services\Planning\Scenarios\ChangeKind')
@use('App\View\ChartScale')
@use('App\View\MoneyFormatter')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $cur = $scenario->currency;
    $money = fn (int $m) => MoneyFormatter::format($m, $cur, $locale, $masked);
    $signed = fn (int $m) => ($m > 0 ? '+' : '').$money($m);
    $date = fn ($d, string $fmt = 'j F Y') => \Carbon\CarbonImmutable::parse($d)->locale($locale)->translatedFormat($fmt);
    $ruleName = fn ($rule) => $rule->description ?: ($rule->category->name ?? '—');
    $pill = 'rounded-[3px] px-3 py-1.5 text-sm';
    $tones = ['ok' => 'good', 'tight' => 'accent', 'short' => 'bad'];
    // Türün kullandığı alanlar: tarayıcı yalnızca bunları gösterir.
    $fields = fn (ChangeKind $k) => implode(' ', array_keys(array_filter([
        'rule' => $k->needsRule(), 'amount' => $k->needsAmount(), 'percent' => $k->needsPercent(), 'months' => ! $k->isOnce(),
    ])));
    $selected = old('kind', $kind->value);
    $direction = old('direction', $editing?->percent !== null && $editing->percent < 0 ? 'down' : 'up');
    $earliest = $editing && $editing->starts_on->lessThan($today) ? $editing->starts_on : $today;
@endphp
<x-layouts.app :title="$scenario->name">
    <p class="mb-2 text-sm"><a href="{{ route('scenarios.index') }}" class="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{{ __('scenarios.back') }}</a></p>
    <x-ui.page-header :title="$scenario->name">
        <x-slot:action>
            <details class="text-sm" @if ($errors->getBag('rename')->any()) open @endif>
                <summary class="cursor-pointer text-ink-2 hover:text-ink">{{ __('scenarios.form.rename') }}</summary>
                <form method="POST" action="{{ route('scenarios.update', $scenario->id) }}" class="mt-2 flex items-end gap-2">
                    @csrf
                    @method('PUT')
                    <x-ui.field name="name" :label="__('scenarios.form.renameField')" :value="$scenario->name" bag="rename" maxlength="80" required />
                    <x-ui.button variant="quiet">{{ __('scenarios.form.save') }}</x-ui.button>
                </form>
            </details>
        </x-slot:action>
    </x-ui.page-header>

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-8">
            @if ($result === null)
                <x-ui.alert tone="info">{{ __('scenarios.list.noForecast') }}</x-ui.alert>
            @else
                <nav aria-label="{{ __('scenarios.range.label') }}" class="inline-flex rounded-[3px] border border-rule-strong p-0.5">
                    @foreach (ScenarioController::RANGES as $r)
                        <a href="{{ route('scenarios.show', ['scenario' => $scenario->id, 'ay' => $r]) }}" @if ($r === $months) aria-current="page" @endif
                            @class([$pill, 'bg-ink text-paper' => $r === $months, 'text-ink-2 hover:text-ink' => $r !== $months])>{{ __('scenarios.range.months', ['count' => $r]) }}</a>
                    @endforeach
                </nav>

                <div class="space-y-3">
                    <p class="flex flex-wrap items-baseline gap-2 text-ink">
                        <x-ui.tag :tone="$tones[$result['verdict']]">{{ __('scenarios.verdict.'.$result['verdict'].'.tag') }}</x-ui.tag>
                        <span>{{ __('scenarios.verdict.'.$result['verdict'].'.body', ['date' => $result['first_negative'] ? $date($result['first_negative']) : '']) }}</span>
                    </p>
                    @if ($result['first_negative'] && $plan['first_negative'])
                        <p class="text-sm text-ink-2">{{ __('scenarios.verdict.planShort', ['date' => $date($plan['first_negative'])]) }}</p>
                    @endif
                    <dl class="figures grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="stat-tile rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('scenarios.result.end') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($result['end_minor']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-3">{{ __('scenarios.result.plan') }}: {{ $money($plan['end_minor']) }}</dd>
                        </div>
                        <div class="stat-tile rounded-[4px] border border-rule bg-sheet p-4">
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('scenarios.result.diff') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $signed($result['diff_minor']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-3">{{ __('scenarios.result.endOn', ['date' => $date(end($result['points'])['date'])]) }}</dd>
                        </div>
                        <div @class(['stat-tile rounded-[4px] border p-4', 'border-danger bg-danger-wash' => $result['lowest']['minor'] < 0, 'border-rule bg-sheet' => $result['lowest']['minor'] >= 0])>
                            <dt class="text-xs font-medium tracking-wide text-ink-3 uppercase">{{ __('scenarios.result.lowest') }}</dt>
                            <dd class="mt-1 font-serif text-2xl font-semibold text-ink">{{ $money($result['lowest']['minor']) }}</dd>
                            <dd class="mt-0.5 text-xs text-ink-2">{{ $date($result['lowest']['date']) }} · {{ __('scenarios.result.plan') }}: {{ $money($plan['lowest']['minor']) }}</dd>
                        </div>
                    </dl>
                </div>

                @unless ($masked)
                    @php
                        $below = $chart['scale']->ticks[0] < 0;
                        $series = [
                            ['label' => __('scenarios.chart.scenario'), 'key' => 'h-0.5 w-4 rounded-full bg-accent', 'dot' => 'bg-accent'],
                            ['label' => __('scenarios.plan'), 'key' => 'w-4 border-t-2 border-dashed border-ink-3', 'dot' => 'bg-ink-3'],
                        ];
                        $stops = array_map(fn (array $p) => [
                            'x' => $p['x'], 'title' => $date($p['date']), 'values' => [$money($p['scenario']), $money($p['plan'])],
                            'dots' => [$chart['scale']->y($p['scenario']), $chart['scale']->y($p['plan'])],
                            'notes' => [[__('scenarios.chart.diff'), $signed($p['scenario'] - $p['plan'])]],
                        ], $chart['stops']);
                        $axis = array_map(fn (int $i) => [$stops[$i]['x'], $i === 0 ? __('scenarios.chart.today') : $date($chart['stops'][$i]['date'], 'M y')], ChartScale::marks(count($stops), 5));
                        $last = $chart['stops'][count($stops) - 1];
                    @endphp
                    <figure class="rounded-[4px] border border-rule bg-sheet p-4">
                        <figcaption class="flex flex-wrap items-baseline justify-between gap-2">
                            <span class="font-serif text-lg font-semibold text-ink">{{ __('scenarios.chart.title') }}</span>
                            <x-chart.legend :series="$below ? [...$series, ['label' => __('scenarios.chart.zero'), 'key' => 'w-4 border-t-2 border-dashed border-danger']] : $series" />
                        </figcaption>
                        <x-chart.plot class="mt-3" height="h-60" :scale="$chart['scale']" :label="__('scenarios.chart.title')" :$series :points="$stops" :labels="$axis" :tick="fn (int $v) => MoneyFormatter::compact($v, $cur, $locale)">
                            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" class="draw-line absolute inset-0 size-full overflow-visible" aria-hidden="true" focusable="false">
                                @if ($below)
                                    <line x1="0" x2="1000" y1="{{ $chart['scale']->y(0) }}" y2="{{ $chart['scale']->y(0) }}" class="stroke-danger" stroke-width="1.5" stroke-dasharray="6 6" vector-effect="non-scaling-stroke" />
                                @endif
                                <polyline points="{{ $chart['plan'] }}" fill="none" class="stroke-ink-3" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" stroke-dasharray="4 5" vector-effect="non-scaling-stroke" />
                                <polyline points="{{ $chart['scenario'] }}" fill="none" class="stroke-accent" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                            </svg>
                            <span class="pop pointer-events-none absolute left-full size-2.5 -translate-1/2 rounded-full ring-2 ring-sheet bg-ink-3" style="top: {{ $chart['scale']->y($last['plan']) / 10 }}%" aria-hidden="true"></span>
                            <span class="pop pointer-events-none absolute left-full size-2.5 -translate-1/2 rounded-full ring-2 ring-sheet bg-accent" style="top: {{ $chart['scale']->y($last['scenario']) / 10 }}%" aria-hidden="true"></span>
                        </x-chart.plot>
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs text-ink-2 hover:text-ink">{{ __('scenarios.chart.table') }}</summary>
                            <div class="overflow-x-auto">
                                <table class="figures mt-2 w-full text-xs sm:text-sm">
                                    <caption class="sr-only">{{ __('scenarios.chart.caption') }}</caption>
                                    <thead>
                                        <tr class="text-left text-xs text-ink-3">
                                            <th scope="col" class="py-1 font-medium">{{ __('scenarios.chart.date') }}</th>
                                            <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('scenarios.plan') }}</th>
                                            <th scope="col" class="py-1 pl-2 text-right font-medium">{{ __('scenarios.chart.scenario') }}</th>
                                            <th scope="col" class="hidden py-1 pl-2 text-right font-medium sm:table-cell">{{ __('scenarios.chart.diff') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-rule">
                                        @foreach ($chart['rows'] as $row)
                                            <tr>
                                                <th scope="row" class="py-1 text-left font-normal whitespace-nowrap text-ink-2">{{ $date($row['date'], 'j M y') }}</th>
                                                <td class="py-1 pl-2 text-right text-ink-2">{{ $money($row['plan']) }}</td>
                                                <td @class(['py-1 pl-2 text-right font-medium', 'text-danger' => $row['scenario'] < 0, 'text-ink' => $row['scenario'] >= 0])>{{ $money($row['scenario']) }}</td>
                                                <td class="hidden py-1 pl-2 text-right text-ink-2 sm:table-cell">{{ $signed($row['scenario'] - $row['plan']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </figure>
                @endunless
            @endif

            @if ($impact)
                <section aria-labelledby="etki-baslik" class="text-sm">
                    <h2 id="etki-baslik" class="font-serif text-lg font-semibold text-ink">{{ __('scenarios.impact.title') }}</h2>
                    <dl class="figures mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.stat :label="__('scenarios.impact.monthly')" :value="$signed($impact['monthly_minor'])" />
                        <x-ui.stat :label="__('scenarios.impact.left')" :value="$money($impact['left']['after'])" :note="__('scenarios.impact.before', ['value' => $money($impact['left']['before'])])" />
                    </dl>
                    <ul class="mt-3 space-y-1 text-ink-2">
                        @if ($impact['saved_minor'] > 0)<li>{{ __('scenarios.impact.saved', ['amount' => $money($impact['saved_minor'])]) }}</li>@endif
                        @if ($impact['goals'])
                            <li>{{ __('scenarios.impact.goals.'.($impact['goals']['before'] ? ($impact['goals']['after'] ? 'both' : 'lost') : ($impact['goals']['after'] ? 'gained' : 'none')), ['count' => $impact['goals']['count'], 'amount' => $money($impact['goals']['needed_minor'])]) }}</li>
                        @endif
                        <li>{{ __('scenarios.impact.fund', ['before' => $money($impact['fund']['before_minor']), 'after' => $money($impact['fund']['after_minor'])]) }}@if ($impact['fund']['before'] && ! $masked) {{ __('scenarios.impact.covers', ['before' => $impact['fund']['before']['months'], 'after' => $impact['fund']['after']['months']]) }}@endif</li>
                    </ul>
                    <p class="mt-2 text-xs text-ink-3">{{ __('scenarios.impact.assumptions') }}</p>
                </section>
            @endif

            <x-ui.sheet :title="__('scenarios.change.listTitle')" id="degisiklikler">
                @if ($changes->isEmpty())
                    <p class="p-4 text-sm text-ink-2">{{ __('scenarios.change.empty') }}</p>
                @else
                    <ul class="divide-y divide-rule">
                        @foreach ($changes as $change)
                            @php
                                $kindLabel = __('scenarios.change.kinds.'.$change->kind->value);
                                $name = $change->label ?: ($change->rule ? $ruleName($change->rule) : $kindLabel);
                                $effect = $result['effects'][$change->id] ?? null;
                                $limit = $result['limits'][$change->id] ?? null;
                                $orphan = $change->kind->needsRule() && $change->rule === null;
                                $parts = array_filter([
                                    $name === $kindLabel ? null : $kindLabel,
                                    $change->label && $change->rule ? $ruleName($change->rule) : null,
                                    $change->amount_minor !== null ? $money($change->amount_minor) : null,
                                    $change->percent !== null ? __('scenarios.change.'.($change->percent < 0 ? 'decrease' : 'increase'), ['percent' => abs($change->percent)]) : null,
                                    __('scenarios.change.'.($change->kind->isOnce() ? 'on' : 'from'), ['date' => $date($change->starts_on)]),
                                    $change->months !== null ? __('scenarios.change.forMonths', ['count' => $change->months]) : null,
                                ]);
                            @endphp
                            <li @if ($editing?->id === $change->id) aria-current="true" @endif @class(['px-4 py-3', 'bg-accent/5' => $editing?->id === $change->id])>
                                <div class="flex items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-medium break-words text-ink">{{ $name }}</p>
                                    </div>
                                    @if ($effect)
                                        <p class="figures shrink-0 text-right text-sm text-ink"><span class="sr-only">{{ __('scenarios.change.effect') }}: </span>{{ $signed($effect) }}</p>
                                    @endif
                                    <span class="flex shrink-0 gap-0.5">
                                        <a href="{{ route('scenarios.show', ['scenario' => $scenario->id, 'duzenle' => $change->id]) }}#degisiklik-baslik" title="{{ __('scenarios.change.edit') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                            <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('scenarios.change.editSr', ['name' => $name]) }}</span>
                                        </a>
                                        <form method="POST" action="{{ route('scenarios.changes.destroy', [$scenario->id, $change->id]) }}" x-data="confirmSubmit" data-confirm="{{ __('scenarios.change.confirmDelete', ['name' => $name]) }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('scenarios.change.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('scenarios.change.deleteSr', ['name' => $name]) }}</span>
                                            </button>
                                        </form>
                                    </span>
                                </div>
                                <p class="figures text-xs text-ink-3">{{ implode(' · ', $parts) }}</p>
                                @if ($orphan)
                                    <p class="mt-1 text-sm text-danger">{{ __('scenarios.change.ruleDeleted') }}</p>
                                @elseif ($effect === 0)
                                    <p class="mt-1 text-sm text-ink-2">{{ __('scenarios.change.noEffect') }}</p>
                                @endif
                                @if ($limit)
                                    <p class="mt-1 text-sm text-ink-2">
                                        {{ $limit['max_minor'] === 0 ? __('scenarios.limits.maxZero') : __('scenarios.limits.'.($change->kind->isOnce() ? 'maxOnce' : 'maxMonthly'), ['amount' => $money($limit['max_minor'])]) }}
                                        @if ($change->kind->isOnce())
                                            {{ $limit['earliest'] ? __('scenarios.limits.earliest', ['date' => $date($limit['earliest'])]) : __('scenarios.limits.never') }}
                                        @endif
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.sheet>
        </div>

        <aside class="side-column space-y-8">
            @include('scenarios.partials.change-form')

            <section aria-labelledby="yontem-baslik" class="text-sm">
                <h2 id="yontem-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('scenarios.method.title') }}</h2>
                <p class="mt-2 text-ink-2">{{ __('scenarios.method.body') }}</p>
                <p class="mt-2 text-ink-2">{{ __('scenarios.method.limits') }}</p>
                <p class="mt-2 text-ink-2">{{ __('scenarios.method.safe') }}</p>
            </section>
        </aside>
    </div>
</x-layouts.app>

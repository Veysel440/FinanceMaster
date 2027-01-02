{{-- Araç takibi (ADR 0089): son günler ve aylık maliyet, yanda ekleme/düzeltme formu ve kurallar. --}}
@use('App\Models\Vehicle')
@use('App\View\MoneyFormatter')
@use('App\View\MoneyInput')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $money = fn (int $minor, string $currency) => MoneyFormatter::format($minor, $currency, $locale, $masked);
    $mtv = OldInput::text('mtv', $editing === null ? '1' : (string) (int) $editing->mtv);
    $projectId = OldInput::text('project_id', $editing?->project_id);
    $laws = [
        'mtvLaw' => 'MevzuatNo=197&MevzuatTur=1&MevzuatTertip=5',
        'inspectionLaw' => 'MevzuatNo=36213&MevzuatTur=7&MevzuatTertip=5',
        'trafficLaw' => 'MevzuatNo=2918&MevzuatTur=1&MevzuatTertip=5',
        'insuranceLaw' => 'MevzuatNo=11444&MevzuatTur=7&MevzuatTertip=5',
    ];
@endphp
<x-layouts.app :title="__('vehicle.title')">
    <x-ui.page-header :title="__('vehicle.title')" :note="__('vehicle.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($open->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('vehicle.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('vehicle.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('vehicle.list') }}" class="space-y-4">
                    @foreach ($open as $v)
                        @include('vehicles.partials.item')
                    @endforeach
                </ul>
            @endif

            @if ($closed->isNotEmpty())
                <details>
                    <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('vehicle.closedTitle', ['count' => $closed->count()]) }}</summary>
                    <ul class="mt-3 divide-y divide-rule border-y border-rule">
                        @foreach ($closed as $v)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                                <span class="min-w-0 flex-1 break-words text-ink">{{ $v->name }} <span class="figures text-xs text-ink-3">{{ __('vehicle.closedOn', ['date' => $day($v->closed_on)]) }}</span></span>
                                <form method="POST" action="{{ route('vehicles.close', $v->id) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="closed" value="0">
                                    <x-ui.button variant="link">{{ __('vehicle.reopen') }}<span class="sr-only">: {{ $v->name }}</span></x-ui.button>
                                </form>
                                @include('vehicles.partials.delete')
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ $editing ? route('vehicles.update', $editing->id) : route('vehicles.store') }}" class="space-y-4" aria-labelledby="arac-baslik">
                @csrf
                @if ($editing)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="arac-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __($editing ? 'vehicle.form.titleEdit' : 'vehicle.form.titleNew') }}</h2>
                <x-ui.field name="name" :label="__('vehicle.form.fields.name')" :hint="__('vehicle.form.nameHint')" :value="$editing?->name" maxlength="80" required :autofocus="$editing !== null" />
                @foreach (array_keys(Vehicle::DATES) as $field)
                    <x-ui.field :name="$field" type="date" :label="__('vehicle.form.fields.'.$field)" :value="$editing?->{$field}?->toDateString()" :hint="$field === 'inspection_on' ? __('vehicle.form.dateHint') : null" min="2000-01-01" max="2099-12-31" />
                @endforeach
                <x-ui.select name="mtv" :label="__('vehicle.form.fields.mtv')">
                    <option value="1" @selected($mtv === '1')>{{ __('vehicle.form.mtvYes') }}</option>
                    <option value="0" @selected($mtv === '0')>{{ __('vehicle.form.mtvNo') }}</option>
                </x-ui.select>
                <x-ui.field name="mtv_amount" :label="__('vehicle.form.fields.mtv_amount')" :value="$editing?->mtv_minor === null ? null : MoneyInput::value($editing->mtv_minor)" inputmode="decimal" autocomplete="off" :placeholder="__('transactions.form.amountPlaceholder')" :hint="__('vehicle.form.mtvHint')" />
                <x-ui.select name="project_id" :label="__('vehicle.form.fields.project_id')" :hint="__('vehicle.form.projectHint')">
                    <option value="">{{ __('vehicle.form.noProject') }}</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" @selected($projectId === (string) $project->id)>{{ $project->name }}</option>
                    @endforeach
                </x-ui.select>
                <p class="text-sm"><a href="{{ route('projects.index') }}#proje-baslik" class="text-accent underline underline-offset-2">{{ __('vehicle.form.newProject') }}</a></p>
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ __($editing ? 'vehicle.form.save' : 'vehicle.form.add') }}</x-ui.button>
                    @if ($editing)
                        <x-ui.button variant="link" :href="route('vehicles.index')">{{ __('vehicle.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('vehicle.rules.title') }}</h2>
                @foreach (['mtv', 'inspection', 'late', 'insurance', 'exhaust', 'advice'] as $key)
                    <p>{{ __('vehicle.rules.'.$key) }}</p>
                @endforeach
                @foreach ($laws as $key => $query)
                    <p><a href="https://www.mevzuat.gov.tr/mevzuat?{{ $query }}" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('vehicle.rules.'.$key) }}</a></p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

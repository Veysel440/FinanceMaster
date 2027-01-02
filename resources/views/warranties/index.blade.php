{{-- Garanti ve iade takibi (ADR 0086): izlenen ürünler, yanda ekleme/düzeltme formu ve kurallar. --}}
@use('App\Models\Warranty')
@use('App\View\OldInput')
@php
    $locale = app()->getLocale();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $online = OldInput::text('online', $editing === null ? '1' : (string) (int) $editing->online);
@endphp
<x-layouts.app :title="__('warranty.title')">
    <x-ui.page-header :title="__('warranty.title')" :note="__('warranty.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($open->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('warranty.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('warranty.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('warranty.list') }}" class="space-y-4">
                    @foreach ($open as $w)
                        @include('warranties.partials.item')
                    @endforeach
                </ul>
            @endif

            @if ($closed->isNotEmpty())
                <details>
                    <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('warranty.closedTitle', ['count' => $closed->count()]) }}</summary>
                    <ul class="mt-3 divide-y divide-rule border-y border-rule">
                        @foreach ($closed as $w)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                                <span class="min-w-0 flex-1 break-words text-ink">{{ $w->name }} <span class="figures text-xs text-ink-3">{{ __('warranty.closedOn', ['date' => $day($w->closed_on)]) }}</span></span>
                                <form method="POST" action="{{ route('warranties.close', $w->id) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="closed" value="0">
                                    <x-ui.button variant="link">{{ __('warranty.reopen') }}<span class="sr-only">: {{ $w->name }}</span></x-ui.button>
                                </form>
                                @include('warranties.partials.delete')
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        <aside class="side-column space-y-8">
            <form method="POST" action="{{ $editing ? route('warranties.update', $editing->id) : route('warranties.store') }}" class="space-y-4" aria-labelledby="urun-baslik">
                @csrf
                @if ($editing)
                    @method('PUT')
                @else
                    <x-form-once />
                @endif
                <h2 id="urun-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __($editing ? 'warranty.form.titleEdit' : 'warranty.form.titleNew') }}</h2>
                @if ($purchase && ! $editing)
                    <input type="hidden" name="transaction_id" value="{{ $purchase->id }}">
                    <p class="text-sm break-words text-ink-2">{{ __('warranty.form.linked', ['item' => ($purchase->description ?: $purchase->category?->name).' · '.$day($purchase->date)]) }}</p>
                @endif
                @error('transaction_id')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                <x-ui.field name="name" :label="__('warranty.form.fields.name')" :value="$editing?->name ?? \Illuminate\Support\Str::limit((string) $purchase?->description, 80, '')" maxlength="80" required :autofocus="$editing !== null || $purchase !== null" />
                <x-ui.field name="seller" :label="__('warranty.form.fields.seller')" :value="$editing?->seller" maxlength="80" />
                <x-ui.select name="online" :label="__('warranty.form.fields.online')">
                    <option value="1" @selected($online === '1')>{{ __('warranty.online') }}</option>
                    <option value="0" @selected($online === '0')>{{ __('warranty.store') }}</option>
                </x-ui.select>
                <x-ui.field name="delivered_on" type="date" :label="__('warranty.form.fields.delivered_on')" :value="($editing?->delivered_on ?? $purchase?->date)?->toDateString()" :max="$today->toDateString()" required />
                <x-ui.field name="return_days" type="number" :label="__('warranty.form.fields.return_days')" :hint="__('warranty.form.returnHint')" :value="$editing?->return_days" min="0" max="365" />
                <x-ui.field name="warranty_months" type="number" :label="__('warranty.form.fields.warranty_months')" :hint="__('warranty.form.warrantyHint')" :value="$editing === null ? Warranty::LEGAL_MONTHS : $editing->warranty_months" min="0" max="240" required />
                @if ($editing)
                    <x-ui.field name="repair_days" type="number" :label="__('warranty.form.fields.repair_days')" :hint="__('warranty.form.repairHint')" :value="$editing->repair_days" min="0" max="3650" required />
                @endif
                <div class="flex items-center gap-3">
                    <x-ui.button>{{ __($editing ? 'warranty.form.save' : 'warranty.form.add') }}</x-ui.button>
                    @if ($editing || $purchase)
                        <x-ui.button variant="link" :href="route('warranties.index')">{{ __('warranty.form.cancel') }}</x-ui.button>
                    @endif
                </div>
            </form>

            <section aria-labelledby="kurallar-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kurallar-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('warranty.rules.title') }}</h2>
                @foreach (['return', 'exceptions', 'warranty', 'defect', 'advice'] as $key)
                    <p>{{ __('warranty.rules.'.$key) }}</p>
                @endforeach
                <p><a href="https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6502&amp;MevzuatTur=1&amp;MevzuatTertip=5" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('warranty.rules.law') }}</a></p>
                <p><a href="https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=20237&amp;MevzuatTur=7&amp;MevzuatTertip=5" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('warranty.rules.regulation') }}</a></p>
            </section>
        </aside>
    </div>
</x-layouts.app>

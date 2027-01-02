{{-- Gün takibi (ADR 0093): süren günler, yanda ekleme/düzeltme formu ve hesabın açıklaması. --}}
@use('App\Models\SavingsCircle')
@use('App\View\AssetText')
@use('App\View\CircleText')
@use('App\View\OldInput')
@use('App\View\Privacy')
@php
    $locale = app()->getLocale();
    $masked = Privacy::enabled();
    $day = fn ($d) => $d->locale($locale)->translatedFormat('j F Y');
    $asset = OldInput::text('asset', $editing?->asset ?? 'quarter');
    $frequency = OldInput::text('frequency', $editing?->frequency ?? 'monthly');
@endphp
<x-layouts.app :title="__('circle.title')">
    <x-ui.page-header :title="__('circle.title')" :note="__('circle.note')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @if ($open->isEmpty())
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('circle.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('circle.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @else
                <ul aria-label="{{ __('circle.list') }}" class="space-y-4">
                    @foreach ($open as $c)
                        @include('circles.partials.item')
                    @endforeach
                </ul>
            @endif

            @if ($finished->isNotEmpty())
                <details>
                    <summary class="cursor-pointer text-sm text-ink-2 hover:text-ink">{{ __('circle.finished', ['count' => $finished->count()]) }}</summary>
                    <ul class="mt-3 space-y-4">
                        @foreach ($finished as $c)
                            @include('circles.partials.item')
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        <aside class="side-column space-y-8">
            @if ($marking)
                @php($owner = $open->concat($finished)->firstWhere('id', $marking->savings_circle_id))
                @php($target = OldInput::text('target', $lastTarget))
                <form method="POST" action="{{ route('circles.mark', [$owner->id, $marking->number]) }}" class="space-y-4" aria-labelledby="gun-baslik">
                    @csrf @method('PUT')
                    <input type="hidden" name="done" value="1">
                    <h2 id="gun-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold break-words text-ink">{{ __('circle.round.title', ['name' => $owner->name, 'number' => $marking->number]) }}</h2>
                    <p class="figures text-sm text-ink-2">{{ __($marking->mine ? 'circle.mark.taking' : 'circle.mark.giving', ['amount' => CircleText::amount($owner->amountOf($marking), $owner, $locale, $masked)]) }}</p>
                    <x-ui.field name="done_on" type="date" :label="__('circle.mark.day')" :value="$marking->due_on->min($today)->toDateString()" min="2000-01-01" :max="$today->toDateString()" required autofocus />
                    <x-ui.select name="target" :label="__($marking->mine ? 'circle.mark.to' : 'circle.mark.from')" :hint="__('circle.mark.targetHint')">
                        <option value="">{{ __('circle.mark.none') }}</option>
                        @if ($owner->symbol() !== null)
                            <option value="portfolio" @selected($target === 'portfolio')>{{ __($marking->mine ? 'circle.mark.toPortfolio' : 'circle.mark.fromPortfolio') }}</option>
                        @endif
                        @foreach ($accounts as $a)
                            <option value="{{ $a->id }}" @selected($target === (string) $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </x-ui.select>
                    @if ($owner->currency() === null && ! $marking->mine && $accounts !== [])
                        <x-ui.field name="paid" :label="__('circle.mark.paid')" :hint="__('circle.mark.paidHint')" inputmode="decimal" maxlength="20" autocomplete="off" />
                    @endif
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ __($marking->mine ? 'circle.round.markTaken' : 'circle.round.markGiven') }}</x-ui.button>
                        <x-ui.button variant="link" :href="route('circles.index').'#gun-'.$owner->id">{{ __('circle.form.cancel') }}</x-ui.button>
                    </div>
                </form>
            @elseif ($editingRound)
                @php($owner = $open->concat($finished)->firstWhere('id', $editingRound->savings_circle_id))
                <form method="POST" action="{{ route('circles.round', [$owner->id, $editingRound->number]) }}" class="space-y-4" aria-labelledby="gun-baslik">
                    @csrf @method('PUT')
                    <h2 id="gun-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold break-words text-ink">{{ __('circle.round.title', ['name' => $owner->name, 'number' => $editingRound->number]) }}</h2>
                    <x-ui.field name="due_on" type="date" :label="__('circle.round.due_on')" :value="$editingRound->due_on->toDateString()" min="2000-01-01" max="2099-12-31" required autofocus />
                    {{-- Tutarlar gizliyken ad da yazılmaz; alan hiç gitmediğinden kayıtlı ad korunur. --}}
                    @unless ($editingRound->mine || $masked)
                        <x-ui.field name="person" :label="__('circle.round.person')" :hint="__('circle.round.personHint')" :value="$editingRound->person" maxlength="60" autocomplete="off" />
                    @endunless
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ __('circle.form.save') }}</x-ui.button>
                        <x-ui.button variant="link" :href="route('circles.index').'#gun-'.$owner->id">{{ __('circle.form.cancel') }}</x-ui.button>
                    </div>
                </form>
            @else
                <form method="POST" action="{{ $editing ? route('circles.update', $editing->id) : route('circles.store') }}" class="space-y-4" aria-labelledby="gun-baslik">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @else
                        <x-form-once />
                    @endif
                    <h2 id="gun-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __($editing ? 'circle.form.titleEdit' : 'circle.form.titleNew') }}</h2>
                    @if ($editing)
                        <p class="text-sm text-ink-2">{{ __('circle.form.editHint') }}</p>
                    @endif
                    <x-ui.field name="name" :label="__('circle.form.fields.name')" :hint="__('circle.form.nameHint')" :value="$editing?->name" maxlength="80" required :autofocus="$editing !== null" />
                    <x-ui.select name="asset" :label="__('circle.form.fields.asset')">
                        @foreach (SavingsCircle::ASSETS as $value)
                            <option value="{{ $value }}" @selected($asset === $value)>{{ __('circle.asset.'.$value) }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="quantity" :label="__('circle.form.fields.quantity')" :hint="__('circle.form.quantityHint')" :value="$editing ? AssetText::decimal($editing->quantity, $locale, false) : '1'" inputmode="decimal" autocomplete="off" required />
                    <x-ui.field name="rounds" type="number" :label="__('circle.form.fields.rounds')" :hint="__('circle.form.roundsHint')" :value="$editing?->rounds->count()" min="2" :max="SavingsCircle::MAX_ROUNDS" required />
                    <x-ui.field name="shares" type="number" :label="__('circle.form.fields.shares')" :value="$editing?->shares ?? 1" min="1" :max="SavingsCircle::MAX_SHARES" required />
                    <x-ui.field name="turns" :label="__('circle.form.fields.turns')" :hint="__('circle.form.turnsHint')" :value="$editing?->rounds->where('mine', true)->implode('number', ', ')" maxlength="60" autocomplete="off" />
                    <x-ui.select name="frequency" :label="__('circle.form.fields.frequency')">
                        @foreach (SavingsCircle::FREQUENCIES as $value)
                            <option value="{{ $value }}" @selected($frequency === $value)>{{ __('circle.frequency.'.$value) }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.field name="starts_on" type="date" :label="__('circle.form.fields.starts_on')" :value="$editing?->starts_on->toDateString()" min="2000-01-01" max="2099-12-31" required />
                    <div class="flex items-center gap-3">
                        <x-ui.button>{{ __($editing ? 'circle.form.save' : 'circle.form.add') }}</x-ui.button>
                        @if ($editing)
                            <x-ui.button variant="link" :href="route('circles.index')">{{ __('circle.form.cancel') }}</x-ui.button>
                        @endif
                    </div>
                </form>
            @endif

            <section aria-labelledby="nasil-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="nasil-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('circle.info.title') }}</h2>
                @foreach (['state', 'own', 'price', 'record', 'undo'] as $key)
                    <p>{{ __('circle.info.'.$key) }}</p>
                @endforeach
            </section>
        </aside>
    </div>
</x-layouts.app>

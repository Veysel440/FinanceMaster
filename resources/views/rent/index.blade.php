{{-- Kira artışı (ADR 0085). Denemeler kaydedilmez; düzenli ödeme yalnızca onayla değişir (ADR 0088). --}}
@use('App\View\OldInput')
<x-layouts.app :title="__('rent.title')">
    <x-ui.page-header :title="__('rent.title')" :note="__('rent.note')" />

    <div class="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            @forelse ($items as $item)
                @include('rent.partials.item')
            @empty
                <x-ui.sheet>
                    <div class="p-6">
                        <p class="font-serif text-lg text-ink">{{ __('rent.empty') }}</p>
                        <p class="mt-1 text-sm text-ink-2">{{ __('rent.emptyText') }}</p>
                    </div>
                </x-ui.sheet>
            @endforelse
        </div>

        <aside class="side-column space-y-8">
            <section aria-labelledby="ekle-baslik" class="space-y-4">
                <h2 id="ekle-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('rent.form.title') }}</h2>
                @if ($candidates->isEmpty())
                    <p class="text-sm text-ink-2">{{ __('rent.form.noRules') }}</p>
                    <p class="text-sm"><a href="{{ route('recurring.index') }}#kural-baslik" class="text-accent underline underline-offset-2">{{ __('rent.form.addRule') }}</a></p>
                @else
                    <form method="POST" action="{{ route('rent.store') }}" class="space-y-4">
                        @csrf
                        <x-ui.select name="recurring_rule_id" :label="__('rent.form.rule')">
                            @foreach ($candidates as $rule)
                                <option value="{{ $rule->id }}" @selected(OldInput::text('recurring_rule_id', $candidates->first()->id) === (string) $rule->id)>{{ $rule->description ?: ($rule->category->name ?? '—') }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.field name="started_on" type="date" :label="__('rent.form.startedOn')" :hint="__('rent.form.startedOnHint')" :max="$today" required />
                        <x-ui.button class="w-full">{{ __('rent.form.submit') }}</x-ui.button>
                    </form>
                @endif
            </section>

            <section aria-labelledby="kural-baslik" class="space-y-2 text-sm text-ink-2">
                <h2 id="kural-baslik" class="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{{ __('rent.method.title') }}</h2>
                @foreach (['cap', 'month', 'deposit', 'advice'] as $key)
                    <p>{{ __('rent.method.'.$key) }}</p>
                @endforeach
                <p><a href="https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6098&amp;MevzuatTur=1&amp;MevzuatTertip=5" target="_blank" rel="noopener noreferrer" class="text-accent underline underline-offset-2">{{ __('rent.method.law') }}</a></p>
            </section>
        </aside>
    </div>
</x-layouts.app>

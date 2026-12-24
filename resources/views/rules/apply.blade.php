{{--
    Kuralı var olan kayıtlara uygulama: önizleme (hiçbir şey yazmaz) ve onay.
    Onay kuralın önizlemedeki sürümünü taşır; arada kural değiştiyse sunucu
    uygulamaz ve yeni önizlemeye döner.
--}}
@use('App\Actions\Rules\SaveTransactionRule')
@php
    $locale = app()->getLocale();
@endphp
<x-layouts.app :title="__('web.rules.previewTitle', ['name' => $rule->name])">
    <p class="mb-2 text-sm"><a href="{{ route('rules.index') }}" class="inline-flex items-center gap-1 text-ink-2 hover:text-ink"><x-icon name="chevron-left" :size="15" />{{ __('web.rules.back') }}</a></p>
    <x-ui.page-header :title="__('web.rules.previewTitle', ['name' => $rule->name])" :note="__('web.rules.previewNote')" />

    @error('form')
        <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
    @enderror

    <div class="max-w-2xl space-y-6">
        <div>
            <p class="font-serif text-2xl font-semibold text-ink">{{ trans_choice('web.rules.previewCount', $result['changed'], ['count' => $result['changed']]) }}</p>
            <p class="mt-1 text-sm text-ink-2">{{ trans_choice('web.rules.previewMatched', $result['matched'], ['count' => $result['matched']]) }}</p>
            @if ($result['truncated'])
                <p class="mt-1 text-sm text-ink-2">{{ __('web.rules.previewTruncated', ['limit' => SaveTransactionRule::APPLY_LIMIT]) }}</p>
            @endif
        </div>

        @if ($result['changed'] > 0)
            <x-ui.sheet :title="__('web.rules.previewSample')" id="ornek">
                <ul class="divide-y divide-rule">
                    @foreach ($result['sample'] as $t)
                        <li class="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                            <time datetime="{{ $t->date->toDateString() }}" class="figures w-20 shrink-0 text-xs text-ink-3">{{ $t->date->locale($locale)->translatedFormat('j M Y') }}</time>
                            <span class="min-w-0 flex-1 truncate text-ink">{{ $t->description }}</span>
                            <x-ui.amount :minor="$t->amount->minor" :currency="$t->currency" :kind="$t->type" />
                        </li>
                    @endforeach
                </ul>
            </x-ui.sheet>

            <form method="POST" action="{{ route('rules.apply', $rule->id) }}" class="flex flex-wrap items-center gap-3">
                @csrf
                <input type="hidden" name="surum" value="{{ $version }}">
                <p class="w-full text-sm text-ink-2">{{ trans_choice('rules.apply.confirm', $result['changed'], ['name' => $rule->name, 'count' => min($result['changed'], SaveTransactionRule::APPLY_LIMIT), 'category' => $rule->category->name ?? '—']) }}</p>
                @if ($rule->project)<p class="w-full text-sm text-ink-2">{{ __('projects.auto.applyNote', ['name' => $rule->project->name]) }}</p>@endif
                <x-ui.button>{{ __('web.rules.confirm') }}</x-ui.button>
                <x-ui.button variant="link" :href="route('rules.index')">{{ __('rules.form.cancel') }}</x-ui.button>
            </form>
        @else
            <x-ui.button variant="quiet" :href="route('rules.index')">{{ __('web.rules.back') }}</x-ui.button>
        @endif
    </div>
</x-layouts.app>

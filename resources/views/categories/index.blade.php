{{--
    Kategoriler. Düzenleme modu adreste tutulur (?duzenle=ID): sayfa
    JavaScript olmadan da eksiksiz çalışır. Silme onayı Alpine ile eklenir.
--}}
<x-layouts.app :title="__('categories.header.title')">
    <div class="max-w-3xl">
        <x-ui.page-header :title="__('categories.header.title')" :note="__('categories.header.note')">
            <x-slot:action><x-ui.button variant="link" :href="route('expense-classes.index')">{{ __('expenses.title') }}</x-ui.button></x-slot:action>
        </x-ui.page-header>

        @error('category')
            <x-ui.alert tone="danger" class="mb-6">{{ $message }}</x-ui.alert>
        @enderror

        <form method="POST" action="{{ $editing ? route('categories.update', $editing->id) : route('categories.store') }}" class="mb-8 flex flex-wrap items-end gap-2">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <div class="min-w-[14rem] flex-1">
                <x-ui.field name="name" id="category-name"
                    :label="$editing ? __('categories.form.renameLabel') : __('categories.form.newLabel')"
                    :value="$editing?->name" :placeholder="__('categories.form.placeholder')"
                    maxlength="255" required :autofocus="(bool) $editing" />
            </div>
            <x-ui.button>{{ $editing ? __('categories.form.update') : __('categories.form.add') }}</x-ui.button>
            @if ($editing)
                <x-ui.button variant="quiet" :href="route('categories.index')">{{ __('categories.form.cancel') }}</x-ui.button>
            @endif
        </form>

        <div class="grid grid-cols-1 gap-8 sm:grid-cols-2">
            <section aria-labelledby="kendi">
                <h2 id="kendi" class="mb-1 border-b border-ink pb-1.5 font-serif text-lg font-semibold">{{ __('categories.list.ownTitle') }}</h2>
                @if ($own->isEmpty())
                    <p class="py-3 text-sm text-ink-2">{{ __('categories.list.ownEmpty') }}</p>
                @else
                    <ul>
                        @foreach ($own as $category)
                            @php($used = isset($inUse[$category->id]))
                            <li @if ($editing?->id === $category->id) aria-current="true" @endif @class(['flex items-center justify-between gap-3 border-b border-rule py-2', 'bg-accent-wash/60' => $editing?->id === $category->id])>
                                <span class="min-w-0 text-ink">
                                    <span class="break-words">{{ $category->name }}</span>
                                    @if ($used)
                                        <span class="block text-xs text-ink-3">{{ __('web.categories.inUseShort') }}</span>
                                    @endif
                                </span>
                                <span class="flex shrink-0 gap-0.5">
                                    <a href="{{ route('categories.index', ['duzenle' => $category->id]) }}#category-name" title="{{ __('categories.list.edit') }}"
                                        class="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink">
                                        <x-icon name="pencil" :size="15" /><span class="sr-only">{{ __('categories.list.editSr', ['name' => $category->name]) }}</span>
                                    </a>
                                    @unless ($used)
                                        <form method="POST" action="{{ route('categories.destroy', $category->id) }}" x-data="confirmSubmit" data-confirm="{{ __('categories.toast.deleteConfirm') }}" x-on:submit="check">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="{{ __('categories.list.delete') }}" class="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger">
                                                <x-icon name="trash-2" :size="15" /><span class="sr-only">{{ __('categories.list.deleteSr', ['name' => $category->name]) }}</span>
                                            </button>
                                        </form>
                                    @endunless
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="hazir">
                <h2 id="hazir" class="mb-1 border-b border-ink pb-1.5 font-serif text-lg font-semibold">{{ __('categories.list.defaultsTitle') }}</h2>
                <ul>
                    @foreach ($defaults as $category)
                        <li class="flex items-center justify-between border-b border-rule py-2 text-ink-2">
                            {{ $category->name }}
                            <span title="{{ __('categories.list.locked') }}" class="text-ink-3">
                                <x-icon name="lock" :size="14" /><span class="sr-only">{{ __('categories.list.locked') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
</x-layouts.app>

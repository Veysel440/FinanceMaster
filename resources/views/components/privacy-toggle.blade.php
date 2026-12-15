{{-- Tutarları gizle / göster: sunucu rakamları hiç yazmaz. JavaScript gerekmez. --}}
@php($hidden = \App\View\Privacy::enabled())
<form method="POST" action="{{ route('privacy.toggle') }}">
    @csrf
    <button type="submit" aria-pressed="{{ $hidden ? 'true' : 'false' }}" title="{{ $hidden ? __('common.privacy.show') : __('common.privacy.hide') }}"
        class="inline-flex items-center gap-2 rounded-[3px] p-1.5 text-sm text-cloth-muted transition-colors hover:bg-cloth-2 hover:text-cloth-ink aria-pressed:text-cloth-ink">
        <x-icon :name="$hidden ? 'eye-off' : 'eye'" :size="17" />
        <span class="sr-only">{{ __('common.privacy.label') }}</span>
    </button>
</form>

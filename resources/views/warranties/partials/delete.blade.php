<form method="POST" action="{{ route('warranties.destroy', $w->id) }}" x-data="confirmSubmit" data-confirm="{{ __('warranty.confirmDelete') }}" x-on:submit="check">
    @csrf @method('DELETE')
    <x-ui.button variant="danger">{{ __('warranty.delete') }}<span class="sr-only">: {{ $w->name }}</span></x-ui.button>
</form>

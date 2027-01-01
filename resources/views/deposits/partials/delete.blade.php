<form method="POST" action="{{ route('deposits.destroy', $d->id) }}" x-data="confirmSubmit" data-confirm="{{ __('deposit.confirmDelete') }}" x-on:submit="check">
    @csrf @method('DELETE')
    <x-ui.button variant="danger">{{ __('deposit.delete') }}<span class="sr-only">: {{ $d->bank }}</span></x-ui.button>
</form>

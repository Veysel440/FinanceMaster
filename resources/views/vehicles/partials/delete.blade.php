<form method="POST" action="{{ route('vehicles.destroy', $v->id) }}" x-data="confirmSubmit" data-confirm="{{ __('vehicle.confirmDelete') }}" x-on:submit="check">
    @csrf @method('DELETE')
    <x-ui.button variant="danger">{{ __('vehicle.delete') }}<span class="sr-only">: {{ $v->name }}</span></x-ui.button>
</form>

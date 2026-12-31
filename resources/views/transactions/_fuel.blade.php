{{-- Yakıt giderinin litresi ve kilometresi (ADR 0090). İzlenen aracı olmayan kullanıcıda ve taksitli işlemde görünmez. --}}
@if ($vehicles->isNotEmpty() && $tx?->managedBy() === null)
    @php
        $vehicleId = \App\View\OldInput::text('fuel_vehicle_id', $defaults['vehicle_id']);
        $full = \App\View\OldInput::text('fuel_full', $fuel === null ? '1' : (string) (int) $fuel->is_full);
    @endphp
    <details class="rounded-[4px] border border-rule" @if ($vehicleId !== '' || $errors->hasAny(['fuel_vehicle_id', 'fuel_km', 'fuel_litres'])) open @endif>
        <summary class="cursor-pointer rounded-[4px] px-4 py-3 text-sm font-medium text-ink-2 hover:text-ink focus-visible:outline-2 focus-visible:outline-accent">{{ __('vehicle.fuel.formTitle') }}</summary>
        <div class="space-y-4 border-t border-rule px-4 py-4">
            <x-ui.select name="fuel_vehicle_id" :label="__('vehicle.fuel.fields.fuel_vehicle_id')" :hint="$tx ? null : __('vehicle.fuel.projectHint')">
                <option value="">{{ __('vehicle.fuel.none') }}</option>
                @foreach ($vehicles as $vehicle)
                    <option value="{{ $vehicle->id }}" @selected($vehicleId === (string) $vehicle->id)>{{ $vehicle->name }}</option>
                @endforeach
            </x-ui.select>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.field name="fuel_km" :label="__('vehicle.fuel.fields.fuel_km')" :value="$fuel?->odometer_km" inputmode="numeric" autocomplete="off" maxlength="12" />
                <x-ui.field name="fuel_litres" :label="__('vehicle.fuel.fields.fuel_litres')" :value="$fuel === null ? null : \App\View\MoneyInput::value($fuel->centilitres)" inputmode="decimal" autocomplete="off" maxlength="12" />
            </div>
            <x-ui.select name="fuel_full" :label="__('vehicle.fuel.fields.fuel_full')" :hint="__('vehicle.fuel.fullHint')">
                <option value="1" @selected($full === '1')>{{ __('vehicle.fuel.fullYes') }}</option>
                <option value="0" @selected($full === '0')>{{ __('vehicle.fuel.fullNo') }}</option>
            </x-ui.select>
        </div>
    </details>
@endif

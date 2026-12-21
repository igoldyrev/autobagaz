@if (isset($selectedVehicle) && request()->filled('vehicle_configuration_id'))
    <input type="hidden" name="vehicle_configuration_id" value="{{ $selectedVehicle->id }}">
    @if (isset($selectedVehicleYear))
        <input type="hidden" name="vehicle_year" value="{{ $selectedVehicleYear }}">
    @endif
@endif

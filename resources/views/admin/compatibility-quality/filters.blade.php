@use('App\Services\VehicleCatalogQuality')
<select name="status" aria-label="Видимость в каталоге">
    <option value="">Любая видимость</option>
    @foreach (VehicleCatalogQuality::STATUSES as $value => $label)
        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
    @endforeach
</select>
<select name="reason" aria-label="Причина">
    <option value="">Все причины</option>
    @foreach (VehicleCatalogQuality::REASONS as $value => $label)
        <option value="{{ $value }}" @selected(request('reason') === $value)>{{ match ($value) {
            'no_racks' => 'Нет подходящих багажников',
            'outside' => 'Марка вне раздела',
            'root' => 'Раздел неактивен или отсутствует',
            default => $label,
        } }}</option>
    @endforeach
</select>

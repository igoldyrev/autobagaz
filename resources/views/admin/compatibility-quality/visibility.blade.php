@use('App\Services\VehicleCatalogQuality')
<span class="status catalog-status--{{ $row->status }}">{{ VehicleCatalogQuality::STATUSES[$row->status] }}</span>
<div class="catalog-detail">
    @if ($row->status === 'excluded')
        {{ VehicleCatalogQuality::REASONS[$row->reason] }}
    @elseif ($row->level === 'configuration')
        Багажников — {{ $row->count }}
        @if (!$row->count)
            · {{ VehicleCatalogQuality::REASONS[$row->reason] }}
        @endif
    @else
        {{ VehicleCatalogQuality::REASONS[$row->reason] }} · {{ $row->count }} из {{ $row->total }}
    @endif
</div>
<div class="catalog-actions">
    @php($ids = array_values($row->ids))
    @if ($row->status === 'visible')
        <a class="text-link" href="{{ route('catalog.autobagazhniki.'.($row->level === 'make' ? '' : $row->level.'.').'show', $row->slugs) }}">На сайте</a>
    @endif
    @if ($row->reason === 'root')
        @if (auth()->user()->hasPermission('categories.manage'))
            <a class="text-link" href="{{ route('admin.catalog-categories.index') }}">Разделы каталога</a>
        @endif
    @elseif ($row->status === 'excluded')
        @php($target = $row->blockedBy ?? 'make')
        @php($depth = array_search($target, array_keys($row->ids)) + 1)
        <a class="text-link" href="{{ route('admin.vehicles.vehicle-'.$target.'s.edit', array_slice($ids, 0, $depth)) }}">{{ $row->reason === 'outside' ? 'Проверить разделы марки' : 'Проверить активность' }}</a>
    @elseif ($row->level === 'configuration')
        <a class="text-link" href="{{ route('admin.fitments.index', ['vehicle_configuration_id' => $row->id, 'quality' => $row->reason === 'no_fitments' ? null : 'linked']) }}">{{ $row->reason === 'no_fitments' ? 'Подобрать группу' : 'Связанные группы' }}</a>
    @elseif ($row->reason !== 'full')
        @php($next = ['make' => 'models', 'model' => 'generations', 'generation' => 'configurations'][$row->level])
        @if ($row->total)
            <a class="text-link" href="{{ route('admin.vehicles.vehicle-'.$next.'.index', [...$ids, 'status' => 'hidden']) }}">Пустые варианты</a>
        @else
            <a class="text-link" href="{{ route('admin.vehicles.vehicle-'.$next.'.index', $ids) }}">Проверить список</a>
            <a class="text-link" href="{{ route('admin.vehicles.vehicle-'.$next.'.create', $ids) }}">Добавить</a>
        @endif
    @endif
</div>

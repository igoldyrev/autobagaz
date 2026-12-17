@extends('layouts.admin')
@section('title', 'Поколения '.$vehicleModel->name)
@section('body')
<div class="admin-shell">@include('admin.partials.header')<main class="admin-content admin-content--wide">@include('admin.partials.flash')
<div class="page-heading"><div><p class="eyebrow">Поколения</p><h1>{{ $vehicleMake->name }} {{ $vehicleModel->name }}</h1></div><a class="button button--primary button--inline" href="{{ route('admin.vehicles.vehicle-generations.create', [$vehicleMake, $vehicleModel]) }}">Добавить поколение</a></div>
@include('admin.partials.help', ['title' => 'Работа с поколениями', 'text' => 'Поколение объединяет годы выпуска одной версии модели. Внутри поколения создаются конечные конфигурации с разными кузовами и типами крыши.', 'items' => ['Поиск проверяет только название поколения.', 'Пустой год окончания означает, что поколение выпускается сейчас.', 'Число конфигураций ведёт к вариантам, используемым в подборе совместимости.']])
<form class="toolbar catalog-filters" method="GET">
                @include('admin.compatibility-quality.filters')
                <input name="search" value="{{ request('search') }}" placeholder="Поиск поколения"><button class="button button--secondary">Найти</button></form>
<div class="table-wrap processing-table-wrap"><table class="admin-table processing-table catalog-table"><thead><tr><th>Поколение</th><th>Годы</th><th>Конфигурации</th><th>Активность</th><th>В каталоге</th><th></th></tr></thead><tbody>
@forelse($vehicleGenerations as $generation)
<tr>
    <td class="catalog-wide"><strong>{{ $generation->name }}</strong><br><code>{{ $generation->slug }}</code></td>
    <td data-label="Годы">{{ $generation->year_label }}</td>
    <td data-label="Конфигурации"><a class="text-link" href="{{ route('admin.vehicles.vehicle-configurations.index', [$vehicleMake, $vehicleModel, $generation]) }}">{{ $generation->configurations_count }}</a></td>
    <td data-label="Активность">{{ $generation->is_active ? 'Активно' : 'Отключено' }}</td>
    <td class="catalog-wide">@include('admin.compatibility-quality.visibility', ['row' => $catalog[$generation->id]])</td>
    <td class="catalog-wide catalog-actions"><a class="text-link" href="{{ route('admin.vehicles.vehicle-generations.edit', [$vehicleMake, $vehicleModel, $generation]) }}">Изменить</a></td>
</tr>
@empty<tr>
    <td colspan="6" class="empty-state">Поколения не найдены.</td></tr>@endforelse
</tbody></table></div>@include('admin.partials.pagination', ['paginator' => $vehicleGenerations])
</main></div>
@endsection

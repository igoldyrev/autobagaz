@extends('layouts.admin')

@section('title', 'Модели '.$vehicleMake->name)

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')

        <main class="admin-content admin-content--wide">
            @include('admin.partials.flash')
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Модели автомобилей</p>
                    <h1>{{ $vehicleMake->name }}</h1>
                    <p class="admin-content__lead">Модели относятся к общему справочнику марки и могут использоваться во всех разделах сайта.</p>
                </div>
                <a class="button button--primary button--inline" href="{{ route('admin.vehicles.vehicle-models.create', $vehicleMake) }}">Добавить модель</a>
            </div>

            @include('admin.partials.help', ['title' => 'Работа с моделями', 'text' => 'На этой странице находятся только модели марки '.$vehicleMake->name.'. После создания модели откройте её поколения — совместимость не настраивается непосредственно на уровне модели.', 'items' => ['Поиск проверяет название и адрес модели.', 'Порядок определяет расположение моделей одной марки на сайте.', 'Скрытие модели сохраняет поколения и конфигурации.']])

            <form class="toolbar catalog-filters" method="GET">
                @include('admin.compatibility-quality.filters')

                <label class="visually-hidden" for="search">Поиск модели</label>
                <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Поиск по названию или URL">
                <button class="button button--secondary" type="submit">Найти</button>
                @if (request()->anyFilled(['search', 'status', 'reason']))
                    <a class="text-link" href="{{ route('admin.vehicles.vehicle-models.index', $vehicleMake) }}">Сбросить</a>
                @endif
            </form>

            <div class="table-wrap processing-table-wrap">
                <table class="admin-table processing-table catalog-table">
                    <thead>
                        <tr>
                            <th>Модель</th>
                            <th>URL</th>
                            <th>Порядок</th>
                            <th>Поколения</th>
                            <th>Активность</th>
                            <th>В каталоге</th>
                            <th><span class="visually-hidden">Действия</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($vehicleModels as $vehicleModel)
                            <tr>
                                <td class="catalog-wide">
                                    <div class="entity-title">
                                        @if ($vehicleModel->image_path)
                                            <img src="{{ asset($vehicleModel->image_path) }}" alt="" width="48" height="48">
                                        @else
                                            <span class="entity-title__placeholder" aria-hidden="true">{{ mb_substr($vehicleModel->name, 0, 1) }}</span>
                                        @endif
                                        <strong>{{ $vehicleModel->name }}</strong>
                                    </div>
                                </td>
                                <td data-label="URL"><code>{{ $vehicleModel->slug }}</code></td>
                                <td data-label="Порядок">{{ $vehicleModel->sort_order }}</td>
                                <td data-label="Поколения"><a class="text-link" href="{{ route('admin.vehicles.vehicle-generations.index', [$vehicleMake, $vehicleModel]) }}">{{ $vehicleModel->generations_count }}</a></td>
                                <td data-label="Активность"><span class="status {{ $vehicleModel->is_active ? 'status--active' : 'status--inactive' }}">{{ $vehicleModel->is_active ? 'Активна' : 'Отключена' }}</span></td>
                                <td class="catalog-wide">@include('admin.compatibility-quality.visibility', ['row' => $catalog[$vehicleModel->id]])</td>
                                <td class="catalog-wide catalog-actions"><a class="text-link" href="{{ route('admin.vehicles.vehicle-models.edit', [$vehicleMake, $vehicleModel]) }}">Изменить</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="empty-state">Модели не найдены.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('admin.partials.pagination', ['paginator' => $vehicleModels])
        </main>
    </div>
@endsection

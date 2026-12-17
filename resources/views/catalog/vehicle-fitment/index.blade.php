@extends('layouts.catalog')

@section('title', 'Подбор товаров по автомобилю')
@section('meta_description', 'Подберите автобагажники и аксессуары по марке, модели и кузову автомобиля.')

@section('content')
    <x-breadcrumbs :items="[
        ['name' => 'Главная страница', 'url' => route('home')],
        ['name' => 'Подбор по автомобилю'],
    ]" />

    @include('catalog.vehicle-fitment._picker', ['hero' => true])

    @if ($selectedVehicle)
        <section class="vehicle-fitment-results" aria-label="Результаты подбора">
            <h2>Оборудование для {{ $selectedVehicle->labelForYear($selectedVehicleYear) }}</h2>
            <p class="vehicle-fitment-results__configuration">
                {{ $selectedVehicle->generation->display_name }} · {{ $selectedVehicle->bodyStyle?->name ?: 'кузов не указан' }} · {{ $selectedVehicle->roofType?->name ?: 'крыша не указана' }}
            </p>

            <div class="vehicle-result-categories">
                @foreach ($categoryResults as $categoryResult)
                    @if ($loop->first && $baseProducts->isEmpty())
                        <a class="vehicle-result-category" href="#roof-racks">Багажники · Уточнить совместимость</a>
                        @continue
                    @endif
                    <a class="vehicle-result-category" href="{{ $categoryResult['url'] }}">
                        <span>{{ $categoryResult['name'] }}</span>
                        <strong>{{ $categoryResult['count'] }}</strong>
                    </a>
                @endforeach
            </div>

            <h2 id="roof-racks">Автобагажники</h2>
            @if ($baseProducts->isNotEmpty())
                @include('catalog.products._grid', ['products' => $baseProducts])
            @else
                @include('catalog.vehicle-fitment._consultation', [
                    'source' => 'picker', 'make' => $selectedVehicle->generation->vehicleModel->make,
                    'model' => $selectedVehicle->generation->vehicleModel, 'configuration' => $selectedVehicle,
                    'year' => $selectedVehicleYear,
                ])
            @endif

            <p class="text">Автобоксы и крепления доступны и без подбора багажника. Перед покупкой уточните совместимость с вашими поперечинами или фаркопом.</p>
            <h2 id="auto-boxes">Автомобильные боксы</h2>
            @if ($dependentProducts->isNotEmpty())
                @include('catalog.products._grid', ['products' => $dependentProducts])
            @else
                <div class="records-placeholder records-placeholder--list"><p>В каталоге пока нет доступных автобоксов.</p></div>
            @endif

            <h2 id="bike-racks">Велокрепления</h2>
            @if ($bikeRackProducts->isNotEmpty())
                @include('catalog.products._grid', ['products' => $bikeRackProducts])
            @else
                <div class="records-placeholder records-placeholder--list"><p>В каталоге пока нет доступных велокреплений.</p></div>
            @endif

            <h2 id="ski-racks">Крепления для лыж и сноубордов</h2>
            @if ($skiRackProducts->isNotEmpty())
                @include('catalog.products._grid', ['products' => $skiRackProducts])
            @else
                <div class="records-placeholder records-placeholder--list"><p>В каталоге пока нет доступных креплений для лыж и сноубордов.</p></div>
            @endif
        </section>
    @endif
@endsection

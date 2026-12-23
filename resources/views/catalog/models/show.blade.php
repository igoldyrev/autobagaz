@php
    $vehicle = app(\App\Support\Seo::class)->vehicleName($currentCategory->name, $currentModel->name);
    $pageTitle = "Багажники для {$vehicle}";
@endphp

@extends('layouts.catalog')

@section('title', $currentModel->meta_title ?: $pageTitle)
@section('meta_description', $currentModel->meta_description ?: ($unfilteredProductCount > 0
    ? rtrim($pageTitle, '.').'. Подбор по году выпуска и типу крыши, цены и наличие в Перми.'
    : rtrim($pageTitle, '.').'. Уточните возможность подбора в магазине «Автобагаж» в Перми.'))

@section('content')
    <x-breadcrumbs :items="[
        ['name' => 'Главная страница', 'url' => route('home')],
        ['name' => $rootCategory->name, 'url' => route('catalog.autobagazhniki.index')],
        ['name' => $currentCategory->name, 'url' => route('catalog.autobagazhniki.show', $currentCategory->slug)],
        ['name' => $currentModel->name],
    ]" />

    <h1 class="title title-h1">{{ $pageTitle }}</h1>
    @include('catalog.products._roof_rack_vehicle_notice')

    @if ($generations->isNotEmpty())
        <section aria-label="Поколения {{ $currentModel->name }}">
            <div class="catalog-categories vehicle-body-types-grid">
                @foreach ($generations as $generation)
                    <a
                        class="catalog-category catalog-category--image vehicle-body-card {{ $generation->image_path ? '' : 'vehicle-body-card--without-image' }}"
                        href="{{ route('catalog.autobagazhniki.generation.show', [$currentCategory->slug, $currentModel->slug, $generation->slug]) }}"
                        data-generation-card
                    >
                        @if ($generation->image_path)
                            <img
                                class="catalog-category__image catalog-category__image--provided"
                                src="{{ asset($generation->image_path) }}"
                                alt="{{ $generation->image_alt ?: $currentCategory->name.' '.$currentModel->name.' — '.$generation->display_name }}"
                                width="100"
                                height="100"
                                loading="lazy"
                            >
                        @endif
                        <span class="catalog-category__name">{{ $generation->catalog_label }}</span>
                        <span>{{ $generation->configurations_count }} вариантов</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($unfilteredProductCount > 0)
        @include('catalog.products._filters', ['horizontal' => true])
        @include('catalog.products._filtered_results')
    @elseif (request()->attributes->get('emptyRoofRackBranch'))
        @include('catalog.vehicle-fitment._consultation', ['source' => 'catalog', 'make' => $currentCategory, 'model' => $currentModel ?? null])
    @else
    <div class="catalog-category-hero">
        <img
            class="catalog-category-hero__image catalog-category-hero__image--provided"
            src="{{ asset($currentModel->image_path) }}"
            alt="{{ $currentModel->image_alt ?: $currentCategory->name.' '.$currentModel->name }}"
            width="100"
            height="100"
        >
        <div>
            <p class="text">Товары для этой модели автомобиля будут добавлены на следующем этапе.</p>
            <div class="records-placeholder records-placeholder--list"><p>Нет записей</p></div>
            <a class="link-green" href="{{ route('catalog.autobagazhniki.show', $currentCategory->slug) }}">Вернуться к моделям {{ $currentCategory->name }}</a>
        </div>
    </div>
    @endif
@endsection

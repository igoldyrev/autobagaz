@php
    $generationTitle = $currentGeneration->catalog_label;
    $vehicle = app(\App\Support\Seo::class)->vehicleName($currentCategory->name, $currentModel->name, $generationTitle);
    $pageTitle = "Багажники для {$vehicle}";
@endphp

@extends('layouts.catalog')

@section('title', $pageTitle)
@section('meta_description', $unfilteredProductCount > 0
    ? rtrim($pageTitle, '.').'. Выберите конфигурацию автомобиля и сравните цены в Перми.'
    : rtrim($pageTitle, '.').'. Уточните возможность подбора в магазине «Автобагаж» в Перми.')

@section('content')
    <x-breadcrumbs :items="[
        ['name' => 'Главная страница', 'url' => route('home')],
        ['name' => $rootCategory->name, 'url' => route('catalog.autobagazhniki.index')],
        ['name' => $currentCategory->name, 'url' => route('catalog.autobagazhniki.show', $currentCategory->slug)],
        ['name' => $currentModel->name, 'url' => route('catalog.autobagazhniki.model.show', [$currentCategory->slug, $currentModel->slug])],
        ['name' => $generationTitle],
    ]" />

    <h1 class="title title-h1">{{ $pageTitle }}</h1>
    @include('catalog.products._roof_rack_vehicle_notice')

    @if ($configurations->isNotEmpty())
        <section aria-label="Конфигурации {{ $currentModel->name }} {{ $generationTitle }}">
            <div class="catalog-categories vehicle-body-types-grid">
                @foreach ($configurations as $configuration)
                    <a
                        class="catalog-category catalog-category--image vehicle-body-card {{ $currentGeneration->image_path ? '' : 'vehicle-body-card--without-image' }}"
                        href="{{ route('catalog.autobagazhniki.configuration.show', [$currentCategory->slug, $currentModel->slug, $currentGeneration->slug, $configuration->slug]) }}"
                        data-configuration-card
                    >
                        @if ($currentGeneration->image_path)
                            <img
                                class="catalog-category__image catalog-category__image--provided"
                                src="{{ asset($currentGeneration->image_path) }}"
                                alt="{{ $currentGeneration->image_alt ?: $currentCategory->name.' '.$currentModel->name.' — '.$generationTitle }}"
                                width="100"
                                height="100"
                                loading="lazy"
                            >
                        @endif
                        <span class="catalog-category__name">{{ $configuration->display_name }}</span>
                        <span>{{ $configuration->year_label }}@if($configuration->roofType) · {{ $configuration->roofType->name }}@endif</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($unfilteredProductCount > 0)
        @include('catalog.products._filters', ['horizontal' => true])
        @include('catalog.products._filtered_results')
    @elseif (request()->attributes->get('emptyRoofRackBranch'))
        @include('catalog.vehicle-fitment._consultation', [
            'source' => 'catalog', 'make' => $currentCategory, 'model' => $currentModel,
            'generation' => $currentGeneration, 'configuration' => $currentConfiguration ?? null,
        ])
    @else
        <div class="records-placeholder records-placeholder--list body-type-products-empty">
            <p>Для этого поколения товары пока не добавлены</p>
        </div>
    @endif
@endsection

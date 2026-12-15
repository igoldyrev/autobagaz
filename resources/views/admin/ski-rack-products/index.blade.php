@extends('layouts.admin')
@section('title', 'Крепления для лыж и сноубордов')
@section('body')
<div class="admin-shell">
    @include('admin.partials.header')
    <main class="admin-content admin-content--wide">
        @include('admin.partials.flash')
        <div class="page-heading">
            <div><p class="eyebrow">Товары · отдельный тип</p><h1>Крепления для лыж и сноубордов</h1><p class="admin-content__lead">Список содержит только лыжные крепления и их профильные характеристики.</p></div>
            <div class="heading-actions"><a class="button button--secondary" href="{{ route('admin.products.ski-racks.manufacturers.index') }}">Производители</a><a class="button button--primary button--inline" href="{{ route('admin.products.ski-racks.create') }}">Добавить крепление</a></div>
        </div>
        @include('admin.partials.help', ['title' => 'Работа со списком', 'text' => 'Поиск проверяет название крепления, а фильтр статуса показывает опубликованные или скрытые товары.', 'items' => ['Производитель и вместимость помогают проверить заполненность карточки.', 'Скрытый товар остаётся в базе со всеми характеристиками.', 'Крепления имеют универсальную совместимость.']])
        @include('admin.products._list', ['section' => 'ski-racks'])
    </main>
</div>
@endsection

@extends('layouts.admin')

@section('title', 'Велокрепления')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide">
            @include('admin.partials.flash')
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Товары · отдельный тип</p>
                    <h1>Велокрепления</h1>
                    <p class="admin-content__lead">Список содержит только велокрепления и их профильные характеристики.</p>
                </div>
                <div class="heading-actions"><a class="button button--secondary" href="{{ route('admin.products.bike-racks.manufacturers.index') }}">Производители</a><a class="button button--primary button--inline" href="{{ route('admin.products.bike-racks.create') }}">Добавить велокрепление</a></div>
            </div>

            @include('admin.partials.help', ['title' => 'Работа со списком', 'text' => 'Поиск проверяет название велокрепления, а фильтр статуса отдельно показывает опубликованные или скрытые товары.', 'items' => ['Вид крепления и вместимость помогают проверить заполненность карточки.', 'Скрытый товар остаётся в базе со всеми характеристиками и фотографиями.', 'Велокрепления имеют универсальную совместимость.']])

            @include('admin.products._list', ['section' => 'bike-racks'])
        </main>
    </div>
@endsection

@extends('layouts.admin')

@section('title', 'Автобагажники')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide">
            @include('admin.partials.flash')

            <div class="page-heading">
                <div>
                    <p class="eyebrow">Товары · отдельный тип</p>
                    <h1>Автобагажники</h1>
                    <p class="admin-content__lead">Список содержит только автобагажники. Их особенные характеристики хранятся отдельно от остальных типов товаров.</p>
                </div>
                <div class="heading-actions">
                    <a class="button button--secondary" href="{{ route('admin.products.roof-racks.manufacturers.index') }}">Производители</a>
                    <a class="button button--primary button--inline" href="{{ route('admin.products.roof-racks.create') }}">Добавить автобагажник</a>
                </div>
            </div>

            @include('admin.partials.help', ['title' => 'Работа со списком', 'text' => 'Поиск проверяет название автобагажника, а фильтр статуса отдельно показывает опубликованные или скрытые товары. Оба условия применяются одновременно.', 'items' => ['Число групп применяемости показывает, для скольких наборов автомобилей настроен товар.', 'Скрытый товар остаётся в базе со всеми категориями, фотографиями и связями.', 'Справочник производителей открывается отдельной кнопкой над списком.']])

            @include('admin.products._list', ['section' => 'roof-racks'])
        </main>
    </div>
@endsection

@extends('layouts.admin')

@section('title', 'Автомобильные боксы')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide">
            @include('admin.partials.flash')

            <div class="page-heading">
                <div>
                    <p class="eyebrow">Товары · отдельный тип</p>
                    <h1>Автомобильные боксы</h1>
                    <p class="admin-content__lead">Список содержит только автомобильные боксы и их профильные характеристики.</p>
                </div>
                <div class="heading-actions">
                    <a class="button button--secondary" href="{{ route('admin.products.auto-boxes.manufacturers.index') }}">Производители</a>
                    <a class="button button--primary button--inline" href="{{ route('admin.products.auto-boxes.create') }}">Добавить автомобильный бокс</a>
                </div>
            </div>

            @include('admin.partials.help', ['title' => 'Работа со списком', 'text' => 'Поиск проверяет название автомобильного бокса, а фильтр статуса отдельно показывает опубликованные или скрытые товары. Оба условия применяются одновременно.', 'items' => ['Производитель и объём в таблице помогают быстро проверить заполненность карточек.', 'Скрытый товар остаётся в базе со всеми характеристиками и фотографиями.', 'Автобоксы имеют универсальную совместимость.']])

            @include('admin.products._list', ['section' => 'auto-boxes'])
        </main>
    </div>
@endsection

@extends('layouts.admin')
@use('App\Services\VehicleCatalogQuality')
@section('title', 'Наполнение каталога')
@section('body')
<div class="admin-shell">
    @include('admin.partials.header')
    <main class="admin-content admin-content--wide">
        <a class="text-link" href="{{ route('admin.compatibility.quality') }}">← Качество применяемости</a>
        <h1>Наполнение каталога ({{ $pages->total() }})</h1>
        <form class="toolbar toolbar--fitment-configurations catalog-report" method="GET">
            <input type="hidden" name="catalog" value="1">
            <div class="toolbar__filter-row">
                <select name="make" aria-label="Марка">
                    <option value="">Все марки</option>
                    @foreach ($makes as $make)
                        <option value="{{ $make->id }}" @selected(request()->integer('make') === $make->id)>{{ $make->label }}</option>
                    @endforeach
                </select>
                <select name="model" aria-label="Модель">
                    <option value="">Все модели</option>
                    @foreach ($models as $model)
                        <option data-make="{{ $model->ids['make'] }}" value="{{ $model->id }}" @selected(request()->integer('model') === $model->id)>{{ $model->path }}</option>
                    @endforeach
                </select>
                <select name="level" aria-label="Уровень">
                    <option value="">Все уровни</option>
                    @foreach (VehicleCatalogQuality::LEVELS as $value => $label)
                        <option value="{{ $value }}" @selected(request('level') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @include('admin.compatibility-quality.filters')
            </div>
            <div class="toolbar__search-row">
                <button class="button button--secondary">Применить</button>
                <a class="text-link" href="{{ route('admin.compatibility.quality', ['catalog' => 1]) }}">Сбросить</a>
            </div>
        </form>
        <p class="form-description">Доля показывает, сколько активных вариантов следующего уровня видны в каталоге. Багажник учитывается один раз независимо от остатка и числа групп.</p>
        <div class="table-wrap processing-table-wrap">
            <table class="admin-table processing-table catalog-table">
                <thead><tr><th>Страница</th><th>Видимость и наполнение</th></tr></thead>
                <tbody>
                    @forelse ($pages as $row)
                        <tr>
                            <td class="catalog-wide">{{ $row->path }}</td>
                            <td class="catalog-wide">@include('admin.compatibility-quality.visibility')</td>
                        </tr>
                    @empty
                        <tr><td class="empty-state" colspan="2">Страниц по этим условиям нет.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.partials.pagination', ['paginator' => $pages])
    </main>
</div>
@endsection

@push('scripts')
<script>
    (() => {
        const { make, model } = document.querySelector('.catalog-report').elements;
        const options = Array.from(model.options);
        function updateModels() {
            const selected = model.value;
            model.replaceChildren(...options.filter(option => !make.value || !option.value || option.dataset.make === make.value));
            model.value = selected;
            if (model.selectedIndex < 0) model.selectedIndex = 0;
        }
        make.addEventListener('change', updateModels);
        updateModels();
    })();
</script>
@endpush

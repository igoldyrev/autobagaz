<div class="records-placeholder records-placeholder--list">
    <p>Пока нет подтверждённо совместимых багажников. Менеджер проверит варианты для вашего автомобиля.</p>
    <button type="button" class="selection-link" data-callback-open data-request-type="vehicle_selection"
        data-source="{{ $source }}" data-make="{{ $make->name }}" data-model="{{ $model->name ?? '' }}"
        data-configuration="{{ $configuration->id ?? '' }}" data-year="{{ $year ?? '' }}"
        data-details="{{ $configuration->display_name ?? $generation->display_name ?? '' }}">Заказать индивидуальный подбор</button>
    <a class="link-green" href="tel:+73422889929">Позвонить</a>
    @if ($source === 'catalog')
        <p>Уже есть поперечины? Проверьте совместимость креплений перед покупкой.</p>
        <a class="link-green" href="{{ route('catalog.auto-boxes.index') }}">Автобоксы</a> ·
        <a class="link-green" href="{{ route('catalog.bike-racks.index') }}">Велокрепления</a> ·
        <a class="link-green" href="{{ route('catalog.ski-racks.index') }}">Крепления для лыж</a>
    @endif
</div>

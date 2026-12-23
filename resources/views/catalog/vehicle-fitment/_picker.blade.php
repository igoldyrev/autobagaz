@php
    $pickerVehicle = $selectedVehicle ?? null;
    $pickerModel = $pickerVehicle?->generation?->vehicleModel;
    $pickerMake = $pickerModel?->make;
    $isHero = $hero ?? false;
@endphp

<form
    id="vehicle-picker"
    class="vehicle-picker {{ $isHero ? 'vehicle-picker--hero' : '' }}"
    method="get"
    action="{{ $pickerAction ?? route('catalog.vehicle-fitment.index') }}"
    data-vehicle-picker
    data-selected-configuration="{{ $pickerVehicle?->id }}"
>
    <div>
        @if ($isHero)
            <h1 class="vehicle-picker__title">Багажники и автобоксы для вашего автомобиля</h1>
            <p class="vehicle-picker__lead">Подберём совместимое оборудование за минуту.</p>
        @else
            <h2 class="vehicle-picker__title">Подберите оборудование для автомобиля</h2>
            <p class="vehicle-picker__lead">Выберите кузов с годами выпуска и доступный для него тип крепления.</p>
        @endif
    </div>
    <div class="vehicle-picker__fields">
        <label>
            <span>Марка</span>
            <select required data-vehicle-make>
                <option value="">Марка автомобиля</option>
                @foreach ($vehicleMakes as $vehicleMake)
                    <option value="{{ $vehicleMake->id }}" @selected($pickerMake?->id === $vehicleMake->id)>{{ $vehicleMake->name }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span>Модель</span>
            <select required data-vehicle-model @disabled(! $pickerMake)>
                <option value="">Модель автомобиля</option>
                @if ($pickerMake)
                    @foreach ($pickerMake->models()->active()->get(['id', 'name']) as $vehicleModel)
                        <option value="{{ $vehicleModel->id }}" @selected($pickerModel?->id === $vehicleModel->id)>{{ $vehicleModel->name }}</option>
                    @endforeach
                @endif
            </select>
        </label>
        <label>
            <span>{{ $isHero ? 'Год выпуска и кузов' : 'Кузов и годы' }}</span>
            <select required data-vehicle-bodywork disabled><option value="">Сначала выберите модель</option></select>
        </label>
        <label>
            <span>{{ $isHero ? 'Тип крыши' : 'Тип крепления' }}</span>
            <select required data-vehicle-mounting disabled><option value="">Сначала выберите кузов</option></select>
        </label>
        <input type="hidden" name="vehicle_configuration_id" value="{{ $pickerVehicle?->id }}" data-vehicle-configuration-input>
        <input type="hidden" name="vehicle_year" value="{{ $selectedVehicleYear ?? '' }}">
        @if (($redirectTo ?? null) === 'roof-racks')
            <input type="hidden" name="redirect_to" value="roof-racks">
        @endif
        <button class="vehicle-picker__submit" type="submit" data-vehicle-submit @disabled(! $pickerVehicle)>Показать подходящие товары</button>
    </div>
    <button type="button" class="selection-link" data-callback-open data-vehicle-help
        data-request-type="vehicle_selection" data-source="{{ request()->routeIs('home') ? 'home' : 'picker' }}">Не нашли автомобиль? Заказать индивидуальный подбор</button>
    <p class="vehicle-picker__status" data-vehicle-status aria-live="polite"></p>
    <noscript>
        <p>Для подбора без JavaScript <a href="{{ route('catalog.autobagazhniki.index') }}">выберите марку и модель автомобиля в каталоге</a> или <a href="{{ route('contacts') }}">обратитесь к менеджеру</a>.</p>
    </noscript>
</form>

@once
    @push('scripts')
        <script src="{{ asset('js/vehicle-picker.js') }}?v={{ filemtime(public_path('js/vehicle-picker.js')) }}" defer></script>
    @endpush
@endonce

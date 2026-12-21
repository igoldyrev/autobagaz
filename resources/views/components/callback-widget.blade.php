@php
    $hasErrors = $errors->callback->isNotEmpty();
    $previous = fn ($key, $default = '') => $hasErrors && is_scalar(old($key)) ? old($key) : $default;
@endphp

@if (session('callback_success'))
    <p class="callback-notice" role="status">{{ session('callback_success') }}</p>
@endif

<div class="callback-widget__overlay {{ $hasErrors ? 'is-open' : '' }}" data-callback-overlay></div>
<section class="callback-widget {{ $hasErrors ? 'is-open' : '' }}" data-callback-modal aria-labelledby="callback-title">
    <button class="callback-widget__close" type="button" data-callback-close aria-label="Закрыть">×</button>
    <h2 class="callback-widget__title" id="callback-title">Заказать обратный звонок</h2>
    <p class="callback-widget__lead">Оставьте контакты — менеджер перезвонит вам в ближайшее время.</p>

    <form method="POST" action="{{ route('callback.store') }}" class="callback-widget__form ym-hide-content">
        @csrf
        <input type="hidden" name="callback_token" value="{{ Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="request_type" value="{{ $previous('request_type', 'callback') }}">
        <input type="hidden" name="source" value="{{ $previous('source', 'widget') }}">
        <fieldset data-selection-fields hidden disabled>
            <input type="hidden" name="vehicle_configuration_id" value="{{ $errors->callback->has('vehicle_configuration_id') ? '' : $previous('vehicle_configuration_id') }}">
            @foreach (['vehicle_make' => 'Марка', 'vehicle_model' => 'Модель'] as $field => $label)
                <label class="callback-widget__field">{{ $label }}
                    <input name="{{ $field }}" value="{{ $previous($field) }}" maxlength="80" required>
                </label>
            @endforeach
            <p data-vehicle-summary hidden></p>
            <label class="callback-widget__field">Год выпуска
                <input placeholder="Если известен" name="vehicle_year" type="number" min="1900" max="{{ now()->year + 1 }}" value="{{ $previous('vehicle_year') }}">
            </label>
            <label class="callback-widget__field">Что подобрать?
                <select name="equipment_type" required>
                    @foreach (App\Models\CallbackRequest::EQUIPMENT as $key => $label)
                        <option value="{{ $key }}" @selected($previous('equipment_type') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="callback-widget__field callback-widget__wide">Комментарий (необязательно)
                <textarea name="comment" rows="2" maxlength="1000" placeholder="Например, уже есть поперечины">{{ $previous('comment') }}</textarea>
            </label>
        </fieldset>
        @foreach (collect($errors->callback->getMessages())->except(['name', 'phone', 'personal_data_consent', 'consent_version']) as $messages)
            <p class="callback-widget__error" role="alert">{{ $messages[0] }}</p>
        @endforeach
        <div class="callback-widget__field">
            <label for="callback-name">Ваше имя</label>
            <input id="callback-name" name="name" type="text" value="{{ $previous('name') }}" autocomplete="name" maxlength="120" @error('name', 'callback') aria-invalid="true" aria-describedby="callback-name-error" @enderror required>
            @error('name', 'callback')<p class="callback-widget__error" id="callback-name-error">{{ $message }}</p>@enderror
        </div>
        <div class="callback-widget__field">
            <label for="callback-phone">Телефон</label>
            <input id="callback-phone" name="phone" type="tel" value="{{ $previous('phone') }}" autocomplete="tel" maxlength="32" placeholder="+7 999 123-45-67" @error('phone', 'callback') aria-invalid="true" aria-describedby="callback-phone-error" @enderror required>
            @error('phone', 'callback')<p class="callback-widget__error" id="callback-phone-error">{{ $message }}</p>@enderror
        </div>
        <div class="callback-widget__honeypot" aria-hidden="true">
            <label for="callback-website">Сайт</label>
            <input id="callback-website" name="website" type="text" tabindex="-1" autocomplete="off">
        </div>
        <x-personal-data-consent id="callback-consent" error-bag="callback" />
        <button class="callback-widget__submit" type="submit">Жду звонка</button>
    </form>
</section>

<button class="callback-widget__trigger" type="button" data-callback-open aria-label="Заказать обратный звонок">
    <i class="fa fa-comments-o" aria-hidden="true"></i>
    <span>Перезвонить</span>
</button>

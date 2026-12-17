@php
    $prefill = $prefill ?? null;
    $key = $contact->customer_id.'-'.$section.'-'.($entry?->id ?? 'new');
    $restore = old('editor') === $key;
    $endpoint = 'admin.customers.'.$section.'.';
    $parameters = [$contact->customer_id, $entry?->id];
@endphp
<details class="customer-editor" @if ($restore) open @endif>
    <summary class="text-link">{{ $entry ? 'Изменить' : $title }}</summary>
    <form method="POST" action="{{ $entry ? route($endpoint.'update', $parameters) : route($endpoint.'store', $contact->customer_id) }}">
        @csrf
        @if ($entry) @method('PUT') @endif
        <input type="hidden" name="editor" value="{{ $key }}">
        @if ($section === 'vehicles')
            <label class="field">Марка, модель и год
                <input name="label" maxlength="180" required placeholder="Kia Rio IV, 2020" value="{{ $restore ? old('label') : ($entry?->label ?? $prefill?->vehicleLabel() ?? null) }}">
            </label>
            <label class="field">Кузов, крыша и установленное оборудование
                <textarea name="details" maxlength="1000" placeholder="Седан, гладкая крыша, поперечины Lux">{{ $restore ? old('details') : ($entry?->details ?? $prefill?->vehicleDetailsLabel() ?? null) }}</textarea>
            </label>
        @elseif ($section === 'notes')
            <label class="field">Внутренняя заметка
                <textarea name="body" maxlength="3000" required placeholder="Что важно учесть при следующем обращении?">{{ $restore ? old('body') : $entry?->body }}</textarea>
            </label>
        @else
            @if ($entry)
                <input type="hidden" name="action" value="reschedule">
                <input type="hidden" name="version" value="{{ $restore ? old('version') : $entry->version }}">
            @endif
            <label class="field">Задача
                <input name="task" maxlength="255" required placeholder="Перезвонить по подбору автобокса" value="{{ $restore ? old('task') : $entry?->task }}">
            </label>
            <div class="form-grid">
                <label class="field">Дата и время ({{ config('app.display_timezone') }})
                    <input type="datetime-local" name="due_at" required value="{{ $restore ? old('due_at') : $entry?->due_at->timezone(config('app.display_timezone'))->format('Y-m-d\TH:i') }}">
                </label>
                <label class="field">Ответственный
                    <select name="assignee_id" required>
                        <option value="">Выберите сотрудника</option>
                        @foreach ($managers as $manager)
                            <option value="{{ $manager->id }}" @selected(($restore ? old('assignee_id') : ($entry?->assignee_id ?? auth()->id())) == $manager->id)>{{ $manager->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        @endif
        <button class="button button--primary button--inline" type="submit">{{ $entry ? 'Сохранить' : $title }}</button>
    </form>
    @if ($entry && $section !== 'reminders')
        <form action="{{ route($endpoint.'destroy', $parameters) }}" method="POST" onsubmit="return confirm('Удалить запись из карточки клиента?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="button button--danger button--inline">Удалить</button>
        </form>
    @endif
</details>

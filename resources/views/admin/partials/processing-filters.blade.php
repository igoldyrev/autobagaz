<form method="GET" action="{{ $indexUrl }}" @class(['toolbar', 'processing-filters', 'processing-filters--wide-search' => $wideSearch ?? false])>
    @if ($showOrderSearch ?? false)
        <label class="field processing-filters__search"><span>{{ $searchLabel ?? 'Поиск заказа' }}</span><input type="search" name="search" value="{{ request('search') }}" maxlength="120" placeholder="{{ $searchPlaceholder ?? 'Номер, телефон или email' }}"></label>
        @error('search')<p class="field__error">{{ $message }}</p>@enderror
    @endif
    @isset($requestTypes)
        <label class="field"><span>Тип обращения</span><select name="request_type">
            <option value="">Все типы</option>
            @foreach ($requestTypes as $key => $label)
                <option value="{{ $key }}" @selected(request('request_type') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
    @endisset
    <label class="field"><span>Статус</span><select name="status">
        <option value="">Все статусы</option>
        @foreach ($statusLabels as $value => $label)
            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
        @endforeach
    </select></label>
    <label class="field"><span>Ответственный</span><select name="assignee_id">
        <option value="">Все сотрудники</option>
        @foreach ($managers as $manager)
            <option value="{{ $manager->id }}" @selected((string) request('assignee_id') === (string) $manager->id)>{{ $manager->name }}</option>
        @endforeach
    </select></label>
    <label class="field"><span>Первый ответ</span><select name="response">
        <option value="">Все заявки</option>
        @foreach (['waiting' => 'Без первого ответа', 'overdue' => 'Просроченные', 'answered' => 'Контакт состоялся'] as $value => $label)
            <option value="{{ $value }}" @selected(request('response') === $value)>{{ $label }}</option>
        @endforeach
    </select></label>
    <label class="checkbox processing-filters__mine"><input type="checkbox" name="mine" value="1" @checked(request()->boolean('mine'))> Только мои</label>
    @if ($showOverdueReturnFilter ?? false)
        <label class="checkbox processing-filters__mine"><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue'))> Просрочен возврат</label>
    @endif
    <button type="submit" class="button button--secondary button--inline">Показать</button>
    <a class="button button--secondary button--inline" href="{{ $indexUrl }}">Сбросить</a>
    @if ($showArchiveAction ?? false)
        <button type="submit" class="button button--secondary button--inline" form="archive-selected-records">Архивировать</button>
    @endif
</form>

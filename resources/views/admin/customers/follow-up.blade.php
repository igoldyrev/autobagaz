<section class="admin-card processing-history customer-section" id="reminders">
    <div class="customer-links">
        <h2>Напоминания</h2>
        <a class="text-link" href="{{ route('admin.customers.reminders.index') }}">К списку задач</a>
    </div>
    @include('admin.customers.editor', ['section' => 'reminders', 'entry' => null, 'title' => 'Создать напоминание'])
    <ul>
        @forelse ($reminders as $reminder)
            <li id="reminder-{{ $reminder->id }}">
                <strong>{{ $reminder->task }}</strong>
                @include('admin.customers.reminder-info')
                <p class="table-secondary">Автор — {{ $reminder->author_name }}@if ($reminder->closed_by) · Задачу закрыл сотрудник {{ $reminder->closed_by }} {{ $reminder->updated_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}@endif</p>
                @if ($reminder->status === 'open')
                    <form method="POST" class="customer-links" action="{{ route('admin.customers.reminders.update', [$contact->customer_id, $reminder]) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="version" value="{{ $reminder->version }}">
                        <button class="button button--secondary button--inline" name="action" value="done">Выполнено</button>
                        <button class="button button--secondary button--inline" name="action" value="cancelled">Отменить задачу</button>
                    </form>
                    @include('admin.customers.editor', ['section' => 'reminders', 'entry' => $reminder])
                @endif
            </li>
        @empty
            <li class="table-secondary">Напоминаний пока нет.</li>
        @endforelse
    </ul>
    @include('admin.partials.pagination', ['paginator' => $reminders])
</section>
<section class="admin-card processing-history customer-section" id="vehicles">
    <h2>Автомобили</h2>
    @include('admin.customers.editor', ['section' => 'vehicles', 'entry' => null, 'title' => 'Добавить автомобиль'])
    <ul>
        @foreach ($vehicles as $vehicle)
            <li>
                <strong>{{ $vehicle->label }}</strong>
                @if ($vehicle->details)<p>{{ $vehicle->details }}</p>@endif
                @include('admin.customers.editor', ['section' => 'vehicles', 'entry' => $vehicle])
            </li>
        @endforeach
        @foreach ($sources as $label => $links)
            <li>
                <strong>{{ $label }}</strong>
                <div class="customer-links">
                    @foreach ($links as $url => $source)
                        <a class="text-link" href="{{ $url }}">{{ $source }}</a>
                    @endforeach
                </div>
            </li>
        @endforeach
        @if ($vehicles->isEmpty() && ! $sources)
            <li class="table-secondary">Автомобили пока не указаны.</li>
        @endif
    </ul>
</section>
<section class="admin-card processing-history customer-section" id="notes">
    <h2>Заметки менеджеров</h2>
    @include('admin.customers.editor', ['section' => 'notes', 'entry' => null, 'title' => 'Добавить заметку'])
    <ul>
        @forelse ($notes as $note)
            <li>
                <strong>{{ $note->author_name }}</strong> · <time>{{ $note->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>
                @if ($note->updated_at->gt($note->created_at))<small> · изменено</small>@endif
                <p>{{ $note->body }}</p>
                @if ($note->canEdit(auth()->user()))
                    @include('admin.customers.editor', ['section' => 'notes', 'entry' => $note])
                @endif
            </li>
        @empty
            <li class="table-secondary">Заметок пока нет.</li>
        @endforelse
    </ul>
    @include('admin.partials.pagination', ['paginator' => $notes])
</section>

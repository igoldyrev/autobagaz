@extends('layouts.admin')
@section('title', 'Напоминания')
@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content">
            <div class="page-heading">
                <div><p class="eyebrow">Клиенты</p><h1>Напоминания</h1></div>
                <a class="button button--secondary button--inline" href="{{ route('admin.customers.index') }}">Все клиенты</a>
            </div>
            <form class="toolbar processing-filters" method="GET">
                <label class="field">Задачи
                    <select name="filter">
                        @foreach ($filters as $key => $label)
                            <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button button--primary button--inline">Показать</button>
            </form>
            <section class="admin-card processing-history customer-section">
                <h2>{{ $filters[$filter] }} · {{ $reminders->total() }}</h2>
                <ul>
                    @forelse ($reminders as $reminder)
                        <li>
                            <a class="text-link" href="{{ route('admin.customers.show', [$reminder->customer_id, 'focus' => $reminder->id]) }}#reminder-{{ $reminder->id }}">{{ $reminder->name }}</a>
                            @if ($reminder->names_count > 1)<span class="status">Разные имена</span>@endif
                            · <a href="tel:{{ $reminder->phone }}">{{ App\Support\CustomerPhone::display($reminder->phone) }}</a>
                            <p><strong>{{ $reminder->task }}</strong></p>
                            @include('admin.customers.reminder-info')
                        </li>
                    @empty
                        <li>Нет задач по выбранному фильтру.</li>
                    @endforelse
                </ul>
                @include('admin.partials.pagination', ['paginator' => $reminders])
            </section>
        </main>
    </div>
@endsection

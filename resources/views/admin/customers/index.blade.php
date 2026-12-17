@extends('layouts.admin')

@section('title', 'Клиенты')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide processing-table-page">
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Продажи</p>
                    <h1>Клиенты</h1>
                    <p class="admin-content__lead">Контактов в списке — {{ $customers->total() }}. Обращения сгруппированы по номеру телефона.</p>
                </div>
                <div class="customer-links">
                    <a class="button button--secondary button--inline" href="{{ route('admin.customers.analytics') }}">Аналитика</a>
                    <a class="button button--primary button--inline" href="{{ route('admin.customers.reminders.index') }}">Напоминания</a>
                </div>
            </div>
            <form method="GET" class="toolbar processing-filters">
                <label class="field processing-filters__search"><span>Поиск клиента</span>
                    <input type="search" name="search" value="{{ request('search') }}" maxlength="120" placeholder="Имя, телефон или email">
                </label>
                <label class="field"><span>Обращения и заказы</span>
                    <select name="filter">
                        <option value="">Все клиенты</option>
                        @foreach ($filters as $key => $label)
                            <option value="{{ $key }}" @selected(request('filter') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button button--inline" type="submit">Показать</button>
                <a class="button button--secondary button--inline" href="{{ route('admin.customers.index') }}">Сбросить</a>
            </form>
            <div class="table-wrap processing-table-wrap">
                <table class="admin-table processing-table">
                    <thead><tr><th>Клиент</th><th>Консультации</th><th>Прокат</th><th>Заказы</th><th>Покупки</th><th>Последнее обращение</th></tr></thead>
                    <tbody>
                    @forelse ($customers as $contact)
                        <tr class="admin-table__linked-row">
                            <td data-label="Клиент">
                                <a class="admin-table__row-link" href="{{ route('admin.customers.show', $contact->customer_id) }}" aria-label="Карточка клиента {{ $contact->name }}"></a>
                                <strong>{{ $contact->name }}</strong>
                                @if ($contact->names_count > 1)<span class="status">Разные имена</span>@endif
                                <br><a href="tel:{{ $contact->phone }}">{{ App\Support\CustomerPhone::display($contact->phone) }}</a>
                            </td>
                            <td data-label="Консультации">{{ $contact->callbacks }}</td>
                            <td data-label="Прокат">{{ $contact->rentals }}</td>
                            <td data-label="Заказы">{{ $contact->orders }}</td>
                            <td data-label="Покупки">{{ number_format($contact->spent, 2, ',', ' ') }} ₽</td>
                            <td data-label="Последнее обращение">{{ Illuminate\Support\Carbon::parse($contact->last_at)->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">Клиентов не найдено.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin.partials.pagination', ['paginator' => $customers])
            <p class="admin-content__lead">В сумму покупок входят оплаченные завершённые заказы без возврата оплаты.</p>
        </main>
    </div>
@endsection

@extends('layouts.admin')

@section('title', 'Карточка клиента')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content">
            @include('admin.partials.flash')
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Клиент с {{ Illuminate\Support\Carbon::parse($contact->first_at)->timezone(config('app.display_timezone'))->format('d.m.Y') }}</p>
                    <h1>{{ $contact->name }}</h1>
                    <a class="text-link" href="tel:{{ $contact->phone }}">{{ App\Support\CustomerPhone::display($contact->phone) }}</a>
                </div>
                <a class="button button--secondary button--inline" href="{{ route('admin.customers.index') }}">Все клиенты</a>
            </div>
            @if ($contact->names_count > 1)
                <p class="admin-content__lead"><span class="status">Разные имена</span> Номером могут пользоваться несколько человек. Уточните имя перед обсуждением заказа.</p>
            @endif
            <section class="admin-card order-details">
                <h2>Обращения</h2>
                <p>Консультации — {{ $contact->callbacks }} · Прокат — {{ $contact->rentals }} · Заказы — {{ $contact->orders }}</p>
                <strong>Сумма покупок — {{ number_format($contact->spent, 2, ',', ' ') }} ₽</strong>
            </section>
            <nav class="toolbar customer-links" aria-label="Разделы карточки">
                <a href="#reminders" class="text-link">Напоминания</a>
                <a href="#vehicles" class="text-link">Автомобили</a>
                <a href="#notes" class="text-link">Заметки</a>
                <a href="#history" class="text-link">История</a>
            </nav>
            @include('admin.customers.follow-up')
            <section class="admin-card processing-history customer-section" id="history">
                <h2>История клиента</h2>
                <p class="admin-content__lead">У обращений показан текущий статус. Журнал изменений хранится 180 дней.</p>
                <ul>
                    @foreach ($events as $event)
                        <li>
                            <time>{{ $event->date }}</time> · <a class="text-link" href="{{ $event->url }}">{{ $event->label }}</a>
                            @if ($event->vehicle_make)
                                · {{ app(App\Support\Seo::class)->vehicleName($event->vehicle_make, $event->vehicle_model, (string) $event->vehicle_year) }}
                            @endif
                            @if ($event->event_id)
                                <p><strong>{{ $event->manager }}</strong> · {{ $event->description }}</p>
                            @else
                                <span class="status processing-status processing-status--{{ $event->status }}">{{ $event->status_label }}</span>
                                @if ($event->archived_at)<span class="status status--inactive">В архиве</span>@endif
                                <p>{{ $event->name }}@if ($event->email) · {{ $event->email }}@endif @if ($event->total !== null) · {{ number_format($event->total, 2, ',', ' ') }} ₽@endif</p>
                                <p>Ответственный — {{ $event->manager ?? 'Не назначен' }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @include('admin.partials.pagination', ['paginator' => $events])
            </section>
        </main>
    </div>
@endsection

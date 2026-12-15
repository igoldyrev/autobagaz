@extends('layouts.admin')

@section('title', 'Панель управления')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')

        <main class="admin-content">
            @php($today = now(config('app.display_timezone')))
            <div class="dashboard-title">
                <h1>Обзор</h1>
                <time datetime="{{ $today->toDateString() }}">{{ $today->locale('ru')->isoFormat('D MMMM YYYY') }}</time>
            </div>

            @if ($metrics)
                <section class="dashboard-metrics" aria-label="Заказы и заявки">
                    @foreach ($metrics as $metric)
                        <a @class(['dashboard-metric', 'dashboard-metric--pending' => $metric['count'] && ($metric['priority'] ?? true)]) href="{{ $metric['url'] }}">
                            <span>{{ $metric['label'] }}</span>
                            <strong>{{ $metric['count'] }}</strong>
                            @include('admin.partials.icon', ['icon' => $metric['icon']])
                        </a>
                    @endforeach
                </section>
            @endif

            <div class="dashboard-workspace">
                <div class="dashboard-column">
                    <section class="dashboard-panel" aria-labelledby="attention-title">
                        <h2 id="attention-title">Требует внимания</h2>
                        @forelse ($attentionItems as $item)
                            <a @class(['dashboard-attention-item', 'dashboard-attention-item--priority' => $item['priority'] ?? false]) href="{{ $item['url'] }}">
                                <strong>{{ $item['count'] }}</strong>
                                <span>{{ $item['label'] }}</span>
                                <span aria-hidden="true">→</span>
                            </a>
                        @empty
                            <p class="dashboard-panel__empty">Сейчас нет задач, требующих внимания.</p>
                        @endforelse
                    </section>

                    @if ($canManageOrders)
                        <section class="dashboard-panel" aria-labelledby="recent-orders-title">
                            <div class="dashboard-panel__heading">
                                <h2 id="recent-orders-title">Последние заказы</h2>
                                <a class="text-link" href="{{ route('admin.orders.index') }}">Все заказы</a>
                            </div>
                            @forelse ($recentOrders as $order)
                                <a class="dashboard-order" href="{{ route('admin.orders.show', $order) }}">
                                    <span>
                                        <strong>{{ $order->number }}</strong>
                                        <time datetime="{{ $order->created_at->toAtomString() }}">{{ $order->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>
                                    </span>
                                    <span class="status processing-status processing-status--{{ $order->status }}">{{ $order->statusLabel() }}</span>
                                    <strong>{{ number_format($order->total, 0, ',', ' ') }} ₽</strong>
                                </a>
                            @empty
                                <div class="dashboard-orders-empty">
                                    @include('admin.partials.icon', ['icon' => 'orders'])
                                    <p>Пока нет заказов вне архива.</p>
                                    <a class="text-link" href="{{ route('admin.orders.archive') }}">Открыть архив</a>
                                </div>
                            @endforelse
                        </section>
                    @endif
                </div>

                <div class="dashboard-column">
                    <section class="dashboard-panel" aria-labelledby="quick-actions-title">
                        <h2 id="quick-actions-title">Быстрые действия</h2>
                        <div class="dashboard-actions">
                            @if ($canManageOrders)
                                <a href="{{ route('admin.orders.index', ['mine' => 1]) }}">@include('admin.partials.icon', ['icon' => 'orders']) Мои заказы</a>
                            @endif
                            @if ($canManageProducts)
                                <a href="{{ route('admin.products.roof-racks.create') }}">@include('admin.partials.icon', ['icon' => 'box']) Добавить багажник</a>
                                <a href="{{ route('admin.products.auto-boxes.create') }}">@include('admin.partials.icon', ['icon' => 'box']) Добавить автобокс</a>
                                <a href="{{ route('admin.stock.index') }}">@include('admin.partials.icon', ['icon' => 'stock']) Проверить остатки</a>
                            @endif
                            @if ($canManageVehicles)
                                <a href="{{ route('admin.compatibility.preview') }}">@include('admin.partials.icon', ['icon' => 'link']) Проверить совместимость</a>
                                <a href="{{ route('admin.compatibility.quality') }}">@include('admin.partials.icon', ['icon' => 'car']) Качество применяемости</a>
                            @endif
                            @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_CATEGORIES))
                                <a href="{{ route('admin.catalog-categories.index') }}">@include('admin.partials.icon', ['icon' => 'grid']) Разделы и категории</a>
                            @elseif (! $canManageOrders && ! $canManageProducts && ! $canManageVehicles)
                                <a href="{{ route('home') }}" target="_blank" rel="noopener">@include('admin.partials.icon', ['icon' => 'external']) Открыть сайт</a>
                            @endif
                        </div>
                    </section>
                </div>
            </div>

            @if ($productStatistics)
                <section class="dashboard-section" aria-labelledby="product-statistics-title">
                    <div class="dashboard-section__heading">
                        <h2 id="product-statistics-title">Статистика по товарам</h2>
                        <span>Всего / опубликовано</span>
                    </div>
                    <div class="dashboard-statistics">
                        @foreach ($productStatistics as $statistic)
                            <a class="dashboard-statistic" href="{{ $statistic['url'] }}">
                                <span class="dashboard-statistic__label">{{ $statistic['label'] }}</span>
                                <strong>{{ $statistic['total'] }}</strong>
                                <span>Опубликовано: {{ $statistic['active'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($orderStatistics)
                <section class="dashboard-section" aria-labelledby="order-statistics-title">
                    <div class="dashboard-section__heading">
                        <h2 id="order-statistics-title">Статистика по заказам</h2>
                        <span>Без архивных заказов</span>
                    </div>
                    <div class="dashboard-statistics">
                        @foreach ($orderStatistics as $statistic)
                            <a class="dashboard-statistic" href="{{ $statistic['url'] }}">
                                <span class="dashboard-statistic__label">{{ $statistic['label'] }}</span>
                                <strong>{{ $statistic['total'] }}</strong>
                                <span>На сумму: {{ number_format($statistic['amount'], 0, ',', ' ') }} ₽</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($recentActivities !== null)
                <section class="dashboard-panel dashboard-panel--activity" aria-labelledby="recent-activity-title">
                    <div class="dashboard-panel__heading">
                        <h2 id="recent-activity-title">Последние изменения</h2>
                        <a class="text-link" href="{{ route('admin.activity.index') }}">Весь журнал</a>
                    </div>
                    @forelse ($recentActivities as $activity)
                        <div class="dashboard-activity-item">
                            <span>{{ $activity->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</span>
                            <div>
                                <strong>{{ $activity->user_name }}</strong>
                                <p>{{ $activity->description }}</p>
                            </div>
                            <span class="activity-action activity-action--{{ $activity->action }}">{{ $activity->actionLabel() }}</span>
                        </div>
                    @empty
                        <p class="dashboard-panel__empty">В журнале пока нет записей.</p>
                    @endforelse
                </section>
            @endif

            @include('admin.partials.help', ['title' => 'Как организована админка', 'text' => 'Рабочие разделы доступны по вашим правам. Обычно контент заполняется в последовательности: справочники и категории → товары → автомобили → совместимость.', 'items' => ['Начинайте со справочников, чтобы не создавать дубли прямо во время заполнения товара.', 'Скрытие записи обычно убирает её с сайта без удаления данных и связей.', 'Перед публикацией проверяйте карточку товара и результат совместимости.']])
        </main>
    </div>
@endsection

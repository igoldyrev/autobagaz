@extends('layouts.admin')

@section('title', $archived ? 'Архив заказов' : 'Заказы')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide processing-table-page">
            @include('admin.partials.flash')
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Продажи</p>
                    <h1>{{ $archived ? 'Архив заказов' : 'Заказы' }}</h1>
                    @unless ($archived)<p class="admin-content__lead">Оплата, резерв и этап выполнения учитываются отдельно.</p>@endunless
                </div>
                <a class="button button--secondary button--inline" href="{{ route($archived ? 'admin.orders.index' : 'admin.orders.archive') }}">{{ $archived ? 'К списку заказов' : 'Архив' }}</a>
            </div>
            @unless ($archived)
                @include('admin.orders._help')
            @endunless
            @php($showArchiveAction = ! $archived && $orders->isNotEmpty())
            @include('admin.partials.archive-selection', ['section' => 'admin.orders'])
            @include('admin.partials.processing-filters', [
                'statusLabels' => App\Models\Order::statusLabels(),
                'indexUrl' => route($archived ? 'admin.orders.archive' : 'admin.orders.index'),
                'showOrderSearch' => true,
                'wideSearch' => true,
                'showArchiveAction' => $showArchiveAction,
            ])
            <div class="table-wrap processing-table-wrap order-table-wrap"><table class="admin-table processing-table processing-table--orders">
                <colgroup><col class="processing-table__number"><col class="processing-table__date"><col class="processing-table__status"><col class="processing-table__assignee"><col class="processing-table__customer"><col class="processing-table__vehicle"><col class="processing-table__delivery"><col class="processing-table__amount"></colgroup>
                <thead><tr><th>Номер</th><th>{{ $archived ? 'В архиве с' : 'Дата' }}</th><th>Статус</th><th>Ответственный</th><th>Клиент</th><th>Автомобиль</th><th>Получение</th><th>Сумма</th></tr></thead>
                <tbody>
                @forelse ($orders as $order)
                    <tr class="admin-table__linked-row">
                        <td data-label="Номер">
                            @unless ($archived)
                                <input class="processing-table__select-record" type="checkbox" name="records[]" value="{{ $order->id }}" form="archive-selected-records" aria-label="Выбрать заказ {{ $order->number }}">
                            @endunless
                            <a class="admin-table__row-link" href="{{ route('admin.orders.show', $order) }}" aria-label="Открыть заказ {{ $order->number }}"></a><strong>{{ $order->number }}</strong>
                        </td>
                        @php($date = ($archived ? $order->archived_at : $order->created_at)->timezone(config('app.display_timezone')))
                        <td data-label="{{ $archived ? 'В архиве с' : 'Дата' }}"><time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d.m.Y') }}<small>{{ $date->format('H:i') }}</small></time></td>
                        <td data-label="Статус" data-payment-status="{{ $order->payment_status }}">
                            <span class="status processing-status processing-status--{{ $order->status }}">{{ $order->statusLabel() }}</span>
                            <small>{{ $order->paymentLabel() }}</small>
                            <small>{{ $order->reservationLabel() }}</small>
                            <small>@include('admin.partials.response-status', ['responseRecord' => $order, 'compact' => true])</small>
                        </td>
                        <td data-label="Ответственный">{{ $order->assignee?->name ?? 'Не назначен' }}</td>
                        <td data-label="Клиент"><strong>{{ $order->customer_name }}</strong><br><a href="tel:{{ $order->phone }}">{{ App\Support\CustomerPhone::display($order->phone) }}</a><br><a href="mailto:{{ $order->email }}">{{ $order->email }}</a>@include('admin.partials.customer-link', ['record' => $order, 'compact' => true])</td>
                        <td data-label="Автомобиль">{{ $order->vehicle_snapshot['label'] ?? 'Не указан' }}</td>
                        <td data-label="Получение">{{ $order->effectiveDeliveryMethodLabel() }}</td>
                        <td data-label="Сумма"><strong>{{ number_format((float) $order->total, 0, ',', ' ') }} ₽</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty-state">{{ request()->filled('search') || request()->filled('status') || request()->filled('assignee_id') || request()->boolean('mine') || request()->filled('response') ? 'По выбранным условиям заказы не найдены.' : ($archived ? 'Архив пока пуст.' : 'Заказов пока нет.') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @include('admin.partials.pagination', ['paginator' => $orders])
        </main>
    </div>
@endsection

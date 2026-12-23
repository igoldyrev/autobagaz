@extends('layouts.admin')

@section('title', $archived ? 'Архив консультаций' : 'Консультации')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content admin-content--wide processing-table-page">
            @include('admin.partials.flash')
            @php($showArchiveAction = ! $archived && $callbackRequests->isNotEmpty())
            @include('admin.partials.archive-selection', ['section' => 'admin.callback-requests'])
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Продажи</p>
                    <h1>{{ $archived ? 'Архив консультаций' : 'Консультации' }}</h1>
                    @unless ($archived)<p class="admin-content__lead">Заявки на звонок, подбор оборудования и установку.</p>@endunless
                </div>
                <a class="button button--secondary button--inline" href="{{ route($archived ? 'admin.callback-requests.index' : 'admin.callback-requests.archive') }}">{{ $archived ? 'К списку заявок' : 'Архив' }}</a>
            </div>
            @unless ($archived)
                @include('admin.callback-requests._help')
            @endunless
            @include('admin.partials.processing-filters', [
                'requestTypes' => App\Models\CallbackRequest::TYPES,
                'statusLabels' => App\Models\CallbackRequest::statusLabels(),
                'indexUrl' => route($archived ? 'admin.callback-requests.archive' : 'admin.callback-requests.index'),
                'showOrderSearch' => true,
                'wideSearch' => true,
                'searchLabel' => 'Поиск заявки',
                'searchPlaceholder' => 'Номер, имя или телефон',
                'showArchiveAction' => $showArchiveAction,
            ])
            <div class="table-wrap processing-table-wrap"><table class="admin-table processing-table processing-table--callbacks">
                <colgroup><col class="processing-table__date"><col class="processing-table__status"><col class="processing-table__assignee"><col class="processing-table__customer"></colgroup>
                <thead><tr><th>{{ $archived ? 'В архиве с' : 'Дата' }}</th><th>Статус</th><th>Ответственный</th><th>Клиент</th></tr></thead>
                <tbody>
                @forelse ($callbackRequests as $callbackRequest)
                    <tr class="admin-table__linked-row">
                        @php($date = ($archived ? $callbackRequest->archived_at : $callbackRequest->created_at)->timezone(config('app.display_timezone')))
                        <td data-label="{{ $archived ? 'В архиве с' : 'Дата' }}">
                            @unless ($archived)
                                <input class="processing-table__select-record" type="checkbox" name="records[]" value="{{ $callbackRequest->id }}" form="archive-selected-records" aria-label="Выбрать заявку №{{ $callbackRequest->id }}">
                            @endunless
                            <a class="admin-table__row-link" href="{{ route('admin.callback-requests.show', $callbackRequest) }}" aria-label="Открыть заявку №{{ $callbackRequest->id }}: {{ $callbackRequest->name }}"></a>
                            <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('d.m.Y') }}<small>{{ $date->format('H:i') }}</small></time>
                        </td>
                        <td data-label="Статус"><span class="status processing-status processing-status--{{ $callbackRequest->status }}">{{ $callbackRequest->statusLabel() }}</span><small>@include('admin.partials.response-status', ['responseRecord' => $callbackRequest, 'compact' => true])</small></td>
                        <td data-label="Ответственный">{{ $callbackRequest->assignee?->name ?? 'Не назначен' }}</td>
                        <td data-label="Клиент"><strong>{{ $callbackRequest->name }}</strong>
                            <span class="consultation-type">{{ $callbackRequest->typeLabel() }}</span>
                            @if ($callbackRequest->vehicle_make)
                                <span class="consultation-vehicle">{{ $callbackRequest->vehicleLabel() }}</span>
                            @endif
                            @if ($callbackRequest->phone)<a href="tel:{{ $callbackRequest->phone }}">{{ App\Support\CustomerPhone::display($callbackRequest->phone) }}</a>@endif @include('admin.partials.customer-link', ['record' => $callbackRequest, 'compact' => true])</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-state">{{ request()->hasAny(['request_type', 'search', 'response', 'status', 'mine', 'assignee_id']) ? 'По выбранным условиям заявки не найдены.' : ($archived ? 'Архив пока пуст.' : 'Заявок пока нет.') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @include('admin.partials.pagination', ['paginator' => $callbackRequests])
        </main>
    </div>
@endsection

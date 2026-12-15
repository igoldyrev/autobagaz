@extends('layouts.admin')
@section('title', $archived ? 'Архив заявок на прокат' : 'Заявки на прокат')
@section('body')
<div class="admin-shell">
    @include('admin.partials.header')
    <main class="admin-content admin-content--wide processing-table-page">
        @include('admin.partials.flash')
        @php($showArchiveAction = ! $archived && $records->isNotEmpty())
        @include('admin.partials.archive-selection', ['section' => 'admin.rental-requests'])
        <div class="page-heading">
            <div><p class="eyebrow">Продажи</p><h1>{{ $archived ? 'Архив заявок на прокат' : 'Заявки на прокат' }}</h1></div>
            <a class="button button--secondary button--inline" href="{{ route($archived ? 'admin.rental-requests.index' : 'admin.rental-requests.archive') }}">{{ $archived ? 'К списку заявок' : 'Архив' }}</a>
        </div>
        @unless ($archived)
            @include('admin.rental-requests._help')
        @endunless
        @include('admin.partials.processing-filters', [
            'statusLabels' => App\Models\RentalRequest::statusLabels(),
            'indexUrl' => route($archived ? 'admin.rental-requests.archive' : 'admin.rental-requests.index'),
            'showOrderSearch' => true,
            'wideSearch' => true,
            'searchLabel' => 'Поиск заявки',
            'searchPlaceholder' => 'Номер, имя или телефон',
            'showOverdueReturnFilter' => ! $archived,
            'showArchiveAction' => $showArchiveAction,
        ])
        <div class="table-wrap processing-table-wrap"><table class="admin-table processing-table"><thead><tr><th>Заявка</th><th>Клиент</th><th>Период</th><th>Статус</th><th>Залог</th><th>Ответственный</th></tr></thead><tbody>
            @forelse($records as $rental)<tr class="admin-table__linked-row">
                <td data-label="Заявка">
                    @unless ($archived)
                        <input class="processing-table__select-record" type="checkbox" name="records[]" value="{{ $rental->id }}" form="archive-selected-records" aria-label="Выбрать заявку №{{ $rental->id }}">
                    @endunless
                    <a class="admin-table__row-link" href="{{ route('admin.rental-requests.show', $rental) }}" aria-label="Открыть заявку на прокат №{{ $rental->id }}: {{ $rental->name }}"></a><strong>№{{ $rental->id }}</strong><br>
                    @if ($archived)В архиве с @endif{{ ($rental->archived_at ?? $rental->created_at)->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}
                </td>
                <td data-label="Клиент">{{ $rental->name }}<br><a href="tel:{{ $rental->phone }}">{{ App\Support\CustomerPhone::display($rental->phone) }}</a>@include('admin.partials.customer-link', ['record' => $rental, 'compact' => true])</td>
                <td data-label="Период">{{ $rental->starts_on->format('d.m.Y') }} — {{ $rental->ends_on->format('d.m.Y') }}</td>
                <td data-label="Статус"><span class="status processing-status processing-status--{{ $rental->status }}">{{ $rental->statusLabel() }}</span>@if($rental->isOverdue())<p>Просрочен возврат</p>@endif @include('admin.partials.response-status', ['responseRecord' => $rental, 'compact' => true])</td>
                <td data-label="Залог">{{ $rental->depositLabel() }}</td><td data-label="Ответственный">{{ $rental->assignee?->name ?? 'Не назначен' }}</td>
            </tr>@empty<tr><td colspan="6" class="empty-state">{{ $archived && ! request()->hasAny(['search', 'response', 'status', 'mine', 'assignee_id']) ? 'Архив пока пуст.' : 'Заявок не найдено.' }}</td></tr>@endforelse
        </tbody></table></div>
        @include('admin.partials.pagination', ['paginator' => $records])
    </main>
</div>
@endsection

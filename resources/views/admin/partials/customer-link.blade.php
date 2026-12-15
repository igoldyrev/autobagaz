@if ($record->customer_id)
    @php($prior = $previous[$record->id] ?? null)
    @if ($compact)
        <br><small><a class="text-link" href="{{ route('admin.customers.show', $record->customer_id) }}">{{ $prior ? 'Повторное обращение' : 'Карточка клиента' }}</a></small>
    @else
        <p><a class="text-link" href="{{ route('admin.customers.show', $record->customer_id) }}">Карточка клиента</a></p>
        @if ($prior)
            <p><span class="status">Повторное обращение</span>
                <a class="text-link" href="{{ $prior->url }}">{{ $prior->label }}</a>
                от {{ $prior->date }} · {{ $prior->status_label }}
                @if ($prior->archived_at) · В архиве @endif
            </p>
        @endif
    @endif
@elseif ($record->phone)
    <br><small class="table-secondary">Проверьте номер · нет привязки</small>
@endif

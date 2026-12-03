@if ($receiptError || $receiptLines || $settlements->isNotEmpty())
    <h3>Чеки зачёта предоплаты</h3>
    @if ($receiptError)<p>{{ $receiptError }}</p>@endif
    @foreach ($settlements as $receipt)
        <p>Чек №{{ $receipt->id }} · {{ ['queued' => 'Ожидает отправки', 'pending' => 'Регистрируется', 'succeeded' => 'Зарегистрирован', 'review' => 'Требует сверки', 'canceled' => 'Регистрация отменена'][$receipt->status] }}
            @if ($receipt->receipt_id) · {{ $receipt->receipt_id }} @endif
        </p>
    @endforeach
    @php($remaining = array_filter($receiptLines, fn ($item) => $item['limit'] > $item['recorded']))
    @if ($remaining)
        <form method="POST" action="{{ route('admin.orders.settle', $order) }}">
            @csrf
            <p>Укажите общее количество с начала заказа, включая предыдущие выдачи.</p>
            @foreach ($remaining as $index => $item)
                <label class="field">{{ $item['name'] }}
                    <input type="number" name="quantities[{{ $index }}]" min="{{ $item['recorded'] }}" max="{{ $item['limit'] }}" value="{{ $item['recorded'] }}" required>
                </label>
            @endforeach
            <label><input type="checkbox" name="confirmed" value="1" required> Подтверждаю получение указанных товаров покупателем и выполнение указанных услуг.</label>
            <button type="submit" class="button button--secondary">Зачесть предоплату</button>
        </form>
    @endif
@endif

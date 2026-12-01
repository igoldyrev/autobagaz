<h1>Заказ {{ $order->number }} принят</h1>
<p>Здравствуйте, {{ $order->customer_name }}!</p>
@if (($order->checkout_terms['payment_mode'] ?? null) === 'online')
    @if (app(\App\Services\YookassaPayments::class)->amountFor($order) !== null)
        <p>Мы получили ваш заказ. Оплатить его можно сразу по ссылке «Открыть заказ». После подтверждения оплаты менеджер позвонит, чтобы согласовать сроки поставки и получение.</p>
    @elseif ($order->payment_status === 'paid')
        <p>Оплата подтверждена. Текущий статус заказа доступен по ссылке «Открыть заказ».</p>
    @else
        <p>Мы получили ваш заказ. Статус оплаты доступен по ссылке «Открыть заказ».</p>
    @endif
@else
    <p>Мы получили ваш заказ и свяжемся с вами по телефону для подтверждения.</p>
@endif
@include('checkout._request_notice')
<h2>Состав заказа</h2>
<ul>
@foreach ($order->items as $item)
    <li>{{ $item->product_name }} × {{ $item->quantity }} — {{ number_format((float) $item->total, 0, ',', ' ') }} ₽</li>
@endforeach
</ul>
<p><strong>Итого: {{ number_format((float) $order->total, 0, ',', ' ') }} ₽</strong></p>

<p><a href="{{ $order->customerUrl() }}">Открыть заказ</a></p>
<p>Сохраните эту ссылку и не передавайте её другим людям: она открывает доступ к заказу.</p>

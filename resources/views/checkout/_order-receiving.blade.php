@php
    $isDelivery = ($receivingTerms?->delivery_method ?? $order->delivery_method) === 'delivery';
    $address = $receivingTerms ? $receivingTerms->delivery_address : $order->delivery_address;
    $deliveryCost = $receivingTerms?->delivery_cost;
    $deliveryPrice = $deliveryCost === null
        ? ($isDelivery || $receivingTerms ? 'Пока не рассчитана' : 'Без платы за доставку')
        : number_format((float) $deliveryCost, 2, ',', ' ').' ₽';
@endphp
<section class="order-receiving" aria-label="{{ $receivingTitle }}">
    <p class="order-receiving__summary"><span>{{ $receivingTitle }}</span> <strong>{{ $isDelivery ? 'Доставка' : 'Самовывоз' }}</strong></p>
    <dl class="order-receiving__details">
        @if ($address)
            <div>
                <dt>Адрес</dt>
                <dd>{{ $address }}</dd>
            </div>
        @endif
        <div>
            <dt>Стоимость доставки</dt>
            <dd>{{ $deliveryPrice }}</dd>
        </div>
        @if (filled($receivingTerms?->delivery_terms))
            <div>
                <dt>Сроки и порядок получения</dt>
                <dd>{{ $receivingTerms->delivery_terms }}</dd>
            </div>
        @endif
    </dl>
    @if (! $receivingTerms && $isDelivery)
        <p class="order-note">Доставка в сумму заказа не включена. Если вы заказали установку в магазине, для неё потребуется отдельный визит. Менеджер согласует порядок получения товара и время записи.</p>
    @endif
</section>

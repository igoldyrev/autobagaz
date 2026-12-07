<section class="admin-card order-payment-history" aria-labelledby="order-payment-history-heading">
    <h2 id="order-payment-history-heading">История платежей</h2>
    @if ($paymentEvents->isEmpty() && $paymentAttempts->isEmpty())
        <p>Платёжных записей пока нет.</p>
    @endif
    @if ($paymentEvents->isNotEmpty())
        <h3>Подтверждённые операции</h3>
        <ul class="order-payment-history__entries" role="list">
            @foreach ($paymentEvents as $event)
                <li>
                    <div class="order-payment-history__operation">
                        <strong>{{ $event->typeLabel() }}</strong>
                        <small>{{ $event->providerLabel() }}@if($event->created_at) · <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>@endif</small>
                    </div>
                    <div class="order-payment-history__reference">
                        <small>{{ $event->type === 'refunded' ? 'ID возврата' : 'ID платежа' }}</small>
                        <code>{{ $event->reference }}</code>
                    </div>
                    <strong class="order-payment-history__amount">{{ number_format((float) $event->amount, 2, ',', ' ') }} ₽</strong>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($paymentAttempts->isNotEmpty())
        <h3>Попытки оплаты через ЮKassa</h3>
        <ul class="order-payment-history__entries" role="list">
            @foreach ($paymentAttempts as $attempt)
                <li>
                    <div class="order-payment-history__operation">
                        <strong @class(['order-payment-history__review' => $attempt->status === 'review'])>{{ $attempt->statusLabel() }}</strong>
                        @if ($attempt->created_at)
                            <small>Создана <time datetime="{{ $attempt->created_at->toIso8601String() }}">{{ $attempt->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time></small>
                        @endif
                    </div>
                    <div class="order-payment-history__reference">
                        <small>{{ $attempt->payment_id ? 'ID платежа' : 'ID запроса' }}</small>
                        <code>{{ $attempt->payment_id ?? $attempt->request_id }}</code>
                    </div>
                    <strong class="order-payment-history__amount">{{ number_format((float) $attempt->amount, 2, ',', ' ') }} ₽</strong>
                </li>
            @endforeach
        </ul>
    @endif
</section>

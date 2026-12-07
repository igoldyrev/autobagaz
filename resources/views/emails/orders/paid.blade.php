<h1>Заказ {{ $snapshot['number'] }} оплачен</h1>
@if ($snapshot['test'])
    <p><strong>Тестовая оплата.</strong> Деньги не поступали.</p>
@endif
<p>Сумма оплаты — <strong>{{ number_format((float) $snapshot['amount'], 2, ',', ' ') }} ₽</strong>.</p>
<p>Подтверждена <time datetime="{{ $snapshot['paid_at'] }}">{{ \Illuminate\Support\Carbon::parse($snapshot['paid_at'])->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>.</p>
@if ($snapshot['requires_review'])
    <p>Платёж поступил после окончания резерва или закрытия заказа. Сверьте состояние заказа в админке.</p>
@elseif (! $snapshot['test'])
    <p>Свяжитесь с покупателем, чтобы согласовать сроки поставки и получение заказа.</p>
@endif
<p><a href="{{ $adminUrl }}">Открыть заказ в админке</a></p>

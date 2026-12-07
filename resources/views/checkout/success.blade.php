@extends('layouts.catalog')

@section('title', 'Заказ '.$order->number)
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="checkout-success checkout-order ym-hide-content">
        <h1 class="title title-h1">Заказ № {{ $order->number }}</h1>
        <div class="order-payment" data-payment-status="{{ $order->payment_status }}">
            <p class="order-payment__summary">
                <span>Оплата</span>
                <strong class="order-payment__status">{{ $order->paymentLabel() }}</strong>
            </p>
            @if ($onlinePaymentAmount !== null)
                <form method="POST" action="{{ route('checkout.payment.start', ['order' => $order->access_token]) }}">
                    @csrf
                    <span>К оплате <strong>{{ number_format((float) $onlinePaymentAmount, 2, ',', ' ') }} ₽</strong></span>
                    <button type="submit" class="button button__buy">Оплатить</button>
                </form>
            @endif
        </div>
        @if (session('success'))<p class="order-flash order-flash--success" role="status">{{ session('success') }}</p>@endif
        @if ($errors->any())
            <div class="order-flash order-flash--error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <p>Этап обработки: <strong>{{ $order->statusLabel() }}</strong></p>
        <p>{{ $order->statusDescription() }}</p>
        @unless ($order->isClosed())
            <ol class="order-processing-steps" aria-label="Этапы заказа" role="list">
                @foreach ($order->processingSteps() as $value => $label)
                    <li @if($order->status === $value) aria-current="step" @endif>
                        @unless ($loop->first)<span class="order-processing-steps__arrow" aria-hidden="true">→</span>@endunless
                        <span class="order-processing-steps__label">{{ match ($value) {
                            \App\Models\Order::STATUS_NEW => 'Принят',
                            \App\Models\Order::STATUS_CONFIRMED => 'Подтверждён',
                            \App\Models\Order::STATUS_AWAITING_SUPPLY => 'Поставка',
                            \App\Models\Order::STATUS_READY => 'Готов',
                            default => $label,
                        } }}</span>
                    </li>
                @endforeach
            </ol>
        @endunless
        @include('orders._reservation', ['customerView' => true])
        @include('checkout._order-receiving', ['receivingTitle' => 'Получение', 'receivingTerms' => $acceptedTerms])
        @if ($acceptedTerms)
            <section class="order-terms-panel" aria-labelledby="accepted-order-terms">
                <h2 id="accepted-order-terms">Согласованные условия <span class="order-terms-panel__version">№ {{ $acceptedTerms->version }}</span></h2>
                <p class="order-note">Вы подтвердили эту версию <time datetime="{{ $acceptedTerms->accepted_at->toIso8601String() }}">{{ $acceptedTerms->accepted_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>.</p>
                @include('orders._terms-details', ['terms' => $acceptedTerms, 'hideItems' => true, 'hideComparison' => true, 'customerView' => true])
            </section>
        @endif
        @if ($latestTerms && ! $latestTerms->accepted_at)
            <div class="order-terms-panel">
                <h2>Предложение менеджера <span class="order-terms-panel__version">№ {{ $latestTerms->version }}</span></h2>
                <p class="order-note">Проверьте состав, стоимость, сроки, получение и порядок оплаты.</p>
            </div>
            @if ($acceptedTerms)<p>До вашего подтверждения новых условий сохраняется согласованная версия № {{ $acceptedTerms->version }}.</p>@endif
            @include('checkout._order-receiving', ['receivingTitle' => 'Получение по предложению', 'receivingTerms' => $latestTerms])
            @include('orders._terms-details', ['terms' => $latestTerms, 'hideItems' => true, 'customerView' => true])
            @if ($order->canEditTerms())
                @if ($latestTerms->delivery_cost === null)<p>Стоимость доставки ещё не рассчитана. Её согласуют отдельно; в этой версии вы подтверждаете стоимость товаров и остальные указанные условия.</p>@endif
                <form method="POST" action="{{ route('checkout.terms.accept', ['order' => $order->access_token]) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $latestTerms->version }}">
                    <label><input type="checkbox" name="accept_terms" value="1" required> Я согласен с условиями версии № {{ $latestTerms->version }}, включая состав, цены, сроки, получение и порядок оплаты.</label>
                    <button type="submit" class="button button__buy">Подтвердить условия</button>
                </form>
            @endif

        @endif
        @if ($order->isClosed())<p>Согласование условий этого заказа завершено.</p>@endif
        <details>
            <summary>Условия заказа</summary>
            @include('checkout._request_notice')
            @include('checkout._installation_notice', ['conditionalInstallationNotice' => true])
        </details>
        <a class="button button__buy" href="{{ route('home') }}">Вернуться в каталог</a>
    </section>
@endsection

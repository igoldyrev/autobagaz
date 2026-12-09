@extends('layouts.catalog')

@section('title', 'Корзина')

@section('content')
    <section class="cart-page">
        <h1 class="title title-h1">Корзина</h1>

        @if (session('success'))
            <p class="order-flash order-flash--success" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="order-flash order-flash--error" role="alert">{{ session('error') }}</p>
        @endif

        @forelse ($items as $item)
            <article class="cart-item" data-cart-item data-unit-price="{{ $item['product']->price }}" data-stock="{{ $item['product']->available_stock }}">
                <a href="{{ route('products.show', $item['product']) }}">{{ $item['product']->name }}</a>
                <span>{{ number_format((float) $item['product']->price, 0, ',', ' ') }} ₽</span>
                <form method="POST" action="{{ route('cart.update', $item['product']) }}" class="cart-item__quantity" data-cart-quantity-form>
                    @csrf
                    @method('PATCH')
                    <label for="quantity-{{ $item['product']->id }}">Количество</label>
                    <input id="quantity-{{ $item['product']->id }}" name="quantity" type="number" min="1" max="100" value="{{ $item['quantity'] }}" data-cart-quantity>
                    <noscript><button type="submit">Обновить</button></noscript>
                </form>
                <strong data-cart-line-total>{{ number_format($item['total'], 0, ',', ' ') }} ₽</strong>
                <form method="POST" action="{{ route('cart.destroy', $item['product']) }}">
                    @csrf
                    @method('DELETE')
                    <button class="cart-item__remove" type="submit">Удалить</button>
                </form>
                <p class="cart-item__availability" aria-live="polite">
                    @include('checkout._availability', ['quantity' => $item['quantity'], 'stock' => $item['product']->available_stock])
                </p>
                @if ($item['product']->bikeRack?->mounting_type === 'На фаркоп')
                    <p class="cart-item__installation-condition">Для установки необходим совместимый фаркоп</p>
                @endif
                @if (in_array($item['product']->id, $incompatibleRoofRackIds, true))
                    <p class="cart-item__installation-condition">
                        <strong>Не подходит для выбранного автомобиля.</strong>
                        {{ $selectedVehicle->labelForYear($selectedVehicleYear) }} · {{ $selectedVehicle->display_name }}
                    </p>
                @endif
            </article>
        @empty
            <p class="cart-page__empty">В корзине пока нет товаров.</p>
        @endforelse

        @if ($items->isNotEmpty())
            @if ($installationService)
                <article class="cart-item cart-item--service" data-cart-installation-price="{{ (float) $installationService->price }}">
                    <span>{{ $installationService->name }}@if ($installationService->description)<small>{{ $installationService->description }}</small>@endif</span>
                    <span>{{ number_format((float) $installationService->price, 0, ',', ' ') }} ₽</span>
                    <span>Услуга</span>
                    <strong>{{ number_format((float) $installationService->price, 0, ',', ' ') }} ₽</strong>
                    <form method="POST" action="{{ route('cart.installation-service.destroy') }}">
                        @csrf
                        @method('DELETE')
                        <button class="cart-item__remove" type="submit">Удалить</button>
                    </form>
                </article>
                @include('checkout._installation_notice')
            @endif
            @if ($ownsCrossbars && $roofRackAccessories->isNotEmpty())
                <section class="cart-roof-rack-cross-sell" aria-labelledby="cart-own-crossbars-title">
                    <h2 id="cart-own-crossbars-title">Установка на собственные поперечины</h2>
                    @foreach ($roofRackAccessories as $accessory)
                        <h3><a href="{{ route('products.show', $accessory) }}">{{ $accessory->name }}</a></h3>
                        @include('catalog.products._crossbar_requirements', ['accessory' => $accessory])
                    @endforeach
                    @include('catalog.products._crossbar_preference', ['crossbarPreferenceAction' => route('cart.crossbars.update')])
                </section>
            @elseif ($hasRackAndAccessory)
                @if ($incompatibleRoofRackIds === [])
                    <section class="cart-roof-rack-cross-sell" aria-labelledby="cart-installation-kit-title">
                        <h2 id="cart-installation-kit-title">Багажник и аксессуар в корзине</h2>
                        @foreach ($roofRackAccessories as $accessory)
                            @if ($rack = $compatibleRacksByBox[$accessory->id] ?? null)
                                <p>Совместимость подтверждена: «<a href="{{ route('products.show', $accessory) }}">{{ $accessory->name }}</a>» подходит к багажнику «<a href="{{ route('products.show', $rack) }}">{{ $rack->name }}</a>» на выбранном автомобиле.</p>
                            @else
                                <p>Перед покупкой сверьте требования к установке товара «<a href="{{ route('products.show', $accessory) }}">{{ $accessory->name }}</a>» с параметрами поперечин.</p>
                            @endif
                        @endforeach
                    </section>
                @endif
            @elseif ($recommendedRoofRack)
                <section class="cart-roof-rack-cross-sell" aria-labelledby="cart-roof-rack-cross-sell-title">
                    <h2 id="cart-roof-rack-cross-sell-title">Всё необходимое для установки</h2>
                    <p class="cart-roof-rack-cross-sell__vehicle">Для вашего автомобиля — совместимый багажник:</p>
                    <p><strong><a href="{{ route('products.show', $recommendedRoofRack) }}">{{ $recommendedRoofRack->name }}</a></strong> · {{ number_format((float) $recommendedRoofRack->price, 0, ',', ' ') }} ₽</p>
                    <p class="cart-roof-rack-cross-sell__total">Итого с багажником: {{ number_format((float) $total + (float) $recommendedRoofRack->price, 0, ',', ' ') }} ₽</p>
                    <div class="cart-roof-rack-cross-sell__actions">
                        <form method="POST" action="{{ route('cart.store', $recommendedRoofRack) }}">
                            @csrf
                            <button class="button button__buy" type="submit">Добавить багажник</button>
                        </form>
                        @include('catalog.products._crossbar_preference', ['crossbarPreferenceAction' => route('cart.crossbars.update')])
                    </div>
                </section>
            @elseif ($roofRackAccessory)
                <section class="cart-roof-rack-cross-sell" aria-labelledby="cart-roof-rack-cross-sell-title">
                    <h2 id="cart-roof-rack-cross-sell-title">Для установки требуется багажник на крышу</h2>
                    <p>«<a href="{{ route('products.show', $roofRackAccessory) }}">{{ $roofRackAccessory->name }}</a>» устанавливается на поперечины.</p>
                    <div class="cart-roof-rack-cross-sell__actions">
                        <a class="button button__buy" href="{{ route('catalog.vehicle-fitment.index', ['redirect_to' => 'roof-racks']) }}">Подобрать совместимый багажник</a>
                        @include('catalog.products._crossbar_preference', ['crossbarPreferenceAction' => route('cart.crossbars.update')])
                    </div>
                </section>
            @endif
            <div class="cart-page__total">
                <strong>Товары и услуги: <span data-cart-total>{{ number_format($total, 0, ',', ' ') }} ₽</span></strong>
                @if ($pendingCompatibilityConfirmation)
                    <form class="cart-compatibility-confirmation" method="POST" action="{{ route('cart.confirm-compatibility') }}" data-cart-confirm-compatibility>
                        @csrf
                        <input type="hidden" name="confirmation" value="{{ $pendingCompatibilityConfirmation }}">
                        <p>Если багажник предназначен для другого автомобиля, подтвердите покупку.</p>
                        <button class="button button__buy" type="submit">Подтверждаю покупку и перехожу к оформлению</button>
                    </form>
                @else
                    <a class="button button__buy" href="{{ route('checkout.create') }}" data-cart-checkout>Оформить заказ</a>
                @endif
            </div>
            <p class="order-note">Доставка, если потребуется, рассчитывается отдельно.</p>
            @include('checkout._request_notice')
        @endif

        @if ($recentProducts->isNotEmpty())
            <section class="cart-recently-viewed" aria-labelledby="recently-viewed-title">
                <h2 class="title title-h2" id="recently-viewed-title">Товары, просмотренные ранее</h2>
                @include('catalog.products._grid', ['products' => $recentProducts, 'selectedVehicle' => null])
            </section>
        @endif
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/cart.js') }}?v={{ filemtime(public_path('js/cart.js')) }}" defer></script>
@endpush

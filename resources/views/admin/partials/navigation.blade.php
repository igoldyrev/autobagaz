<nav id="admin-navigation" class="admin-section-nav" aria-label="Разделы панели управления">
    <div class="admin-section-nav__top">
        <a class="admin-header__brand" href="{{ route('admin.dashboard') }}" aria-label="Автобагаж">
            <img src="{{ asset('images/autobagaz-mark.png') }}" width="32" height="32" alt="">
            <span>Автобагаж</span>
        </a>
        <button type="button" class="admin-icon-button admin-nav-close" aria-label="Закрыть меню">
            @include('admin.partials.icon', ['icon' => 'close'])
        </button>
    </div>
    <a href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif title="Главная">
        @include('admin.partials.icon', ['icon' => 'home'])
        <span>Главная</span>
    </a>

    @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_ORDERS))
        <div class="admin-section-nav__heading">Продажи</div>
        <a href="{{ route('admin.customers.index') }}" @if (request()->routeIs('admin.customers.*')) aria-current="page" @endif title="Клиенты">
            @include('admin.partials.icon', ['icon' => 'users'])
            <span>Клиенты</span>
        </a>
        <a href="{{ route('admin.orders.index') }}" @if (request()->routeIs('admin.orders.*')) aria-current="page" @endif title="Заказы">
            @include('admin.partials.icon', ['icon' => 'orders'])
            <span>Заказы</span>
            @if ($newRequests->orders > 0)
                <strong class="admin-nav-count" aria-label="Заказы, новых {{ $newRequests->orders }}">{{ $newRequests->orders }}</strong>
            @endif
        </a>
        <a href="{{ route('admin.rental-requests.index') }}" @if (request()->routeIs('admin.rental-requests.*')) aria-current="page" @endif title="Заявки на прокат">
            @include('admin.partials.icon', ['icon' => 'calendar'])
            <span>Заявки на прокат</span>
            @if ($newRequests->rentals > 0)
                <strong class="admin-nav-count" aria-label="Заявки на прокат, новых {{ $newRequests->rentals }}">{{ $newRequests->rentals }}</strong>
            @endif
        </a>
        <a href="{{ route('admin.callback-requests.index') }}" @if (request()->routeIs('admin.callback-requests.*')) aria-current="page" @endif title="Консультации">
            @include('admin.partials.icon', ['icon' => 'phone'])
            <span>Консультации</span>
            @if ($newRequests->callbacks > 0)
                <strong class="admin-nav-count" aria-label="Консультации, новых {{ $newRequests->callbacks }}">{{ $newRequests->callbacks }}</strong>
            @endif
        </a>
    @endif

    @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_PRODUCTS) || auth()->user()->hasPermission(App\Models\User::PERMISSION_CATEGORIES))
        <div class="admin-section-nav__heading">Каталог</div>
        @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_PRODUCTS))
            <a href="{{ route('admin.stock.index') }}" @if (request()->routeIs('admin.stock.*')) aria-current="page" @endif title="Остатки">
                @include('admin.partials.icon', ['icon' => 'stock'])
                <span>Остатки</span>
            </a>
            <a href="{{ route('admin.products.index') }}" @if (request()->routeIs('admin.products.*')) aria-current="page" @endif title="Товары">
                @include('admin.partials.icon', ['icon' => 'box'])
                <span>Товары</span>
            </a>
        @endif
        @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_CATEGORIES))
            <a href="{{ route('admin.catalog-categories.index') }}" @if (request()->routeIs('admin.catalog-categories.*')) aria-current="page" @endif title="Разделы и категории">
                @include('admin.partials.icon', ['icon' => 'grid'])
                <span>Разделы и категории</span>
            </a>
        @endif
    @endif

    @if (auth()->user()->hasPermission(App\Models\User::PERMISSION_VEHICLES))
        <div class="admin-section-nav__heading">Применяемость</div>
        <a href="{{ route('admin.vehicles.vehicle-makes.index') }}" @if (request()->routeIs('admin.vehicles.*')) aria-current="page" @endif title="Автомобили">
            @include('admin.partials.icon', ['icon' => 'car'])
            <span>Автомобили</span>
        </a>
        <a href="{{ route('admin.fitments.index') }}" @if (request()->routeIs('admin.fitments.*', 'admin.compatibility.*', 'admin.compatibility-overrides.*')) aria-current="page" @endif title="Совместимость">
            @include('admin.partials.icon', ['icon' => 'link'])
            <span>Совместимость</span>
        </a>
    @endif

    @if (auth()->user()->isSuperAdmin())
        <div class="admin-section-nav__heading">Продвижение</div>
        <a href="{{ route('admin.seo.index') }}" @if (request()->routeIs('admin.seo.*')) aria-current="page" @endif title="SEO">
            @include('admin.partials.icon', ['icon' => 'chart'])
            <span>SEO</span>
        </a>
        <div class="admin-section-nav__heading">Система</div>
        <a href="{{ route('admin.users.index') }}" @if (request()->routeIs('admin.users.*', 'admin.activity.*')) aria-current="page" @endif title="Пользователи">
            @include('admin.partials.icon', ['icon' => 'users'])
            <span>Пользователи</span>
        </a>
    @endif
</nav>

@once
    @push('scripts')
        <script src="{{ asset('js/admin-navigation.js') }}?v={{ filemtime(public_path('js/admin-navigation.js')) }}" defer></script>
    @endpush
@endonce

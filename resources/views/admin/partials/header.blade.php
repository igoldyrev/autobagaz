@include('admin.partials.navigation')

<header class="admin-header">
    <button type="button" class="admin-icon-button admin-nav-toggle" aria-controls="admin-navigation" aria-label="Меню">
        @include('admin.partials.icon', ['icon' => 'panel'])
        @isset($newRequests)
            @php($totalNew = $newRequests->orders + $newRequests->rentals + $newRequests->callbacks)
            @if ($totalNew > 0)
                <strong class="admin-nav-count">{{ $totalNew }}</strong>
            @endif
        @endisset
    </button>
    @if (request()->routeIs('admin.dashboard'))
        <span class="admin-header__title">Главная</span>
    @else
        @include('admin.partials.breadcrumbs')
    @endif
    <div class="admin-header__user">
        <a class="admin-header__site" href="{{ route('home') }}" target="_blank" rel="noopener" aria-label="Открыть сайт">
            @include('admin.partials.icon', ['icon' => 'external'])
            <span>Открыть сайт</span>
        </a>
        <details class="user-menu">
            <summary aria-label="Меню профиля, {{ auth()->user()->name }}" @if (request()->routeIs('admin.profile.*')) aria-current="page" @endif>
                <span class="user-menu__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span>{{ auth()->user()->name }}</span>
                <span class="user-menu__chevron" aria-hidden="true">⌄</span>
            </summary>
            <div class="user-menu__dropdown">
                <div class="user-menu__identity">
                    <strong>{{ auth()->user()->name }}</strong>
                    <span>{{ auth()->user()->email }}</span>
                </div>
                <a href="{{ route('admin.profile.show') }}">Мой профиль</a>
                <a href="{{ route('admin.profile.settings.edit') }}">Настройки</a>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit">Выйти</button>
                </form>
            </div>
        </details>
    </div>
</header>

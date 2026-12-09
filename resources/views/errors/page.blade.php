@php
    [$title, $description] = match ($status) {
        400 => ['Неверный запрос', 'Проверьте адрес страницы и попробуйте ещё раз.'],
        401 => ['Требуется вход', 'Войдите в систему, чтобы открыть эту страницу.'],
        402 => ['Требуется оплата', 'Чтобы продолжить, завершите оплату.'],
        403 => ['Доступ ограничен', 'У вас нет доступа к этой странице.'],
        404 => ['Страница не найдена', 'Возможно, ссылка устарела или в адресе есть опечатка.'],
        405 => ['Действие недоступно', 'Откройте страницу заново и попробуйте ещё раз.'],
        410 => ['Страница удалена', 'Посмотрите актуальные разделы на главной странице.'],
        419 => ['Сеанс истёк', 'Откройте страницу заново и повторите действие.'],
        422 => ['Не удалось обработать запрос', 'Проверьте введённые данные и попробуйте ещё раз.'],
        429 => ['Слишком много запросов', 'Подождите немного и попробуйте ещё раз.'],
        500 => ['Ошибка на сайте', 'Не удалось загрузить страницу. Попробуйте ещё раз позже.'],
        503 => ['Сайт временно недоступен', 'Попробуйте зайти чуть позже. Если вам нужна помощь, позвоните нам.'],
        default => $status >= 500
            ? ['Сайт временно недоступен', 'Попробуйте открыть страницу чуть позже.']
            : ['Не удалось открыть страницу', 'Проверьте адрес или перейдите на главную страницу.'],
    };
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="/favicon.ico">
    <title>{{ $title }} | Автобагаж</title>
    <style>
        * { box-sizing: border-box; }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: clamp(16px, 5vw, 48px);
            place-items: center;
            background: #edf3ed;
            color: #0a2a0a;
            font: 1rem/1.5 system-ui, sans-serif;
        }

        main {
            width: min(100%, 42rem);
            padding: clamp(24px, 6vw, 56px);
            border-top: 6px solid #1f5b31;
            border-radius: 12px;
            background: #fff;
            text-align: center;
        }

        img { display: block; width: min(100%, 20rem); height: auto; margin: 0 auto; }
        .error-code { margin: 28px 0 6px; color: #526052; }
        h1 { margin: 0; font-size: clamp(1.75rem, 5vw, 2.5rem); line-height: 1.15; }
        .error-description { margin: 14px auto 24px; max-width: 32rem; color: #526052; }

        .error-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            gap: 12px 20px;
        }

        .error-actions a { padding: 10px 16px; color: #1f5b31; font-weight: 600; }
        .error-actions .error-home { border-radius: 8px; background: #0a2a0a; color: #fff; text-decoration: none; }
        .error-actions .error-home:hover { background: #1f5b31; }
        a:focus-visible { outline: 2px solid #1f5b31; outline-offset: 4px; }
    </style>
</head>
<body>
    <main>
        <img src="/src/common.blocks/header/img/logo.jpg" width="1217" height="201" alt="Автобагаж">
        <p class="error-code">Ошибка {{ $status }}</p>
        <h1>{{ $title }}</h1>
        <p class="error-description">{{ $description }}</p>
        <div class="error-actions">
            <a class="error-home" href="/">На главную</a>
            @if ($status >= 500)
                <a href="tel:+73422889929">+7 342 288 99 29</a>
            @elseif ($status === 401)
                <a href="/admin/login">Войти</a>
            @endif
        </div>
    </main>
</body>
</html>

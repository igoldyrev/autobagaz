@extends('layouts.admin')

@section('title', 'Аналитика по клиентам')

@section('body')
    @php
        $dates = ['date_from' => $from->toDateString(), 'date_to' => $to->toDateString()];
        $link = fn ($key) => route('admin.customers.analytics', $dates + ['segment' => $key]).'#clients';
        $money = fn ($amount) => number_format($amount ?? 0, 2, ',', ' ').' ₽';
        $percent = fn ($count, $base) => $base ? number_format(100 * $count / $base, 1, ',', ' ').'%' : '—';
        $peak = max(1, max(array_column($trend, 'count')));
    @endphp
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content processing-table-page customer-analytics">
            @include('admin.partials.flash')
            <div class="page-heading">
                <div>
                    <p class="eyebrow">Продажи</p>
                    <h1>Аналитика по клиентам</h1>
                    <p class="admin-content__lead">С {{ $from->format('d.m.Y') }} по {{ $to->format('d.m.Y') }} включительно · {{ config('app.display_timezone') }}</p>
                </div>
                <a class="button button--secondary button--inline" href="{{ route('admin.customers.index') }}">Все клиенты</a>
            </div>
            <form method="GET" class="toolbar processing-filters">
                <label class="field">С даты<input name="date_from" type="date" value="{{ $dates['date_from'] }}" required></label>
                <label class="field">По дату<input name="date_to" type="date" value="{{ $dates['date_to'] }}" required></label>
                <button class="button button--primary button--inline">Показать</button>
                @foreach ([7, 30, 90] as $days)
                    <a class="button button--secondary button--inline" href="{{ route('admin.customers.analytics', ['date_from' => $today->subDays($days - 1)->toDateString(), 'date_to' => $today->toDateString()]) }}">{{ $days }} дней</a>
                @endforeach
            </form>
            @if (! $totals->clients)
                <section class="dashboard-panel empty-state">За этот период нет обращений, связанных с клиентами.</section>
            @endif
            <section class="dashboard-metrics" aria-label="Клиенты и покупки">
                @foreach ([
                    ['all', 'Уникальные клиенты', $totals->clients],
                    ['new', 'Новые клиенты', $totals->newcomers ?? 0],
                    ['returning', 'Вернувшиеся клиенты', $totals->clients - $totals->newcomers],
                    ['repeat', 'Повторные покупатели', $totals->repeat_buyers ?? 0],
                    ['buyers', 'Покупатели', $totals->buyers],
                    ['buyers', 'Покупки', $totals->purchases ?? 0],
                    ['buyers', 'Сумма покупок', $money($totals->spent)],
                    ['buyers', 'Средний чек', $totals->purchases ? $money($totals->spent / $totals->purchases) : '—'],
                ] as [$key, $label, $value])
                    <a class="dashboard-metric" href="{{ $link($key) }}"><span>{{ $label }}</span><strong>{{ $value }}</strong></a>
                @endforeach
            </section>
            <div class="dashboard-workspace">
                <section class="dashboard-panel">
                    <div class="dashboard-panel__heading">
                        <h2>Клиенты по датам</h2>
                        <span class="table-secondary">Звонки — {{ $totals->calls - $totals->selections - $totals->installations }} · Подбор — {{ $totals->selections ?? 0 }} · Установка — {{ $totals->installations ?? 0 }} · Прокат — {{ $totals->rentals ?? 0 }} · Заказы — {{ $totals->orders ?? 0 }}</span>
                    </div>
                    @foreach ($trend as $point)
                        <a class="analytics-bar text-link" href="{{ route('admin.customers.analytics', $point['dates']) }}">
                            <span>{{ $point['label'] }}</span>
                            <meter min="0" max="{{ $peak }}" value="{{ $point['count'] }}" aria-label="Уникальные клиенты за {{ $point['label'] }}"></meter>
                            <strong>{{ $point['count'] }}</strong>
                        </a>
                    @endforeach
                    <p class="table-secondary">Нажмите на интервал, чтобы открыть отчёт за эти даты. Клиент учитывается один раз в каждом интервале.</p>
                </section>
                <section class="dashboard-panel">
                    <h2>От консультации до заказа</h2>
                    <p class="analytics-rate">{{ $percent($totals->converted, $totals->callers) }}</p>
                    @foreach ([
                        ['calls', 'Оставили заявку на консультацию', $totals->callers],
                        ['converted', 'Оформили заказ', $totals->converted],
                        ['purchased', 'Совершили покупку', $totals->purchased],
                        ['pending', 'Без заказа · в работе', $totals->pending],
                        ['lost', 'Без заказа · закрыто', $totals->lost],
                    ] as [$key, $label, $value])
                        <a class="analytics-row text-link" href="{{ $link($key) }}"><span>{{ $label }}</span><strong>{{ $value ?? 0 }}</strong></a>
                    @endforeach
                    <p class="table-secondary">Доля клиентов, оформивших заказ после заявки в том же периоде. Отменённые заказы и возвраты исключены.</p>
                </section>
            </div>
            <section class="analytics-section">
                <div class="dashboard-section__heading"><h2>Работа менеджеров</h2><span>По текущему ответственному</span></div>
                <div class="table-wrap processing-table-wrap">
                    <table class="admin-table processing-table">
                        <thead><tr><th>Сотрудник</th><th>Клиенты</th><th>Обращения</th><th>Ответили</th><th>В срок</th><th>Просрочено</th><th>Покупки</th><th>Сумма</th></tr></thead>
                        <tbody>
                            @forelse ($managers as $manager)
                                <tr>
                                    <td data-label="Сотрудник"><strong>{{ $manager->manager ?? 'Не назначен' }}</strong></td>
                                    <td data-label="Клиенты">{{ $manager->clients }}</td>
                                    <td data-label="Обращения">{{ $manager->interactions }}</td>
                                    <td data-label="Ответили">{{ $manager->answered }}</td>
                                    <td data-label="В срок">{{ $percent($manager->on_time, $manager->timed) }}</td>
                                    <td data-label="Просрочено">{{ $manager->overdue }}</td>
                                    <td data-label="Покупки">{{ $manager->purchases }}</td>
                                    <td data-label="Сумма">{{ $money($manager->spent) }}</td>
                                </tr>
                            @empty
                                <tr><td class="empty-state" colspan="8">Нет обращений за период.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="table-secondary">«В срок» — доля своевременных первых ответов среди ответов с известным сроком. «Просрочено» — открытые обращения, которые до сих пор ждут ответа после срока.</p>
            </section>
            <section class="analytics-section" id="clients">
                <div class="dashboard-section__heading">
                    <h2>{{ $segments[$segment] }} · {{ $clients->total() }}</h2>
                    @if ($segment !== 'all')<a class="text-link" href="{{ $link('all') }}">Все клиенты за период</a>@endif
                </div>
                <div class="table-wrap processing-table-wrap">
                    <table class="admin-table processing-table">
                        <thead><tr><th>Клиент</th><th>Консультации</th><th>Прокат</th><th>Заказы</th><th>Покупки</th><th>Сумма покупок</th><th>Последнее обращение</th></tr></thead>
                        <tbody>
                            @forelse ($clients as $client)
                                <tr>
                                    <td data-label="Клиент"><a class="text-link" href="{{ route('admin.customers.show', $client->customer_id) }}">{{ $client->name }} · №{{ $client->customer_id }}</a></td>
                                    <td data-label="Консультации">{{ $client->calls }}</td>
                                    <td data-label="Прокат">{{ $client->rentals }}</td>
                                    <td data-label="Заказы">{{ $client->order_count }}</td>
                                    <td data-label="Покупки">{{ $client->purchases }}</td>
                                    <td data-label="Сумма покупок"><strong>{{ $money($client->spent) }}</strong></td>
                                    <td data-label="Последнее обращение">{{ Illuminate\Support\Carbon::parse($client->last_at)->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td class="empty-state" colspan="7">Клиентов в этой группе нет.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('admin.partials.pagination', ['paginator' => $clients])
            </section>
            <details class="dashboard-panel analytics-section">
                <summary class="text-link">Как считаются показатели</summary>
                <p>Период определяется датой создания заказа или заявки. Статусы и ответственные берутся на текущий момент. Архив учитывается. Обезличенные обращения и записи без привязки к клиенту исключены.</p>
                <p>Новый клиент впервые обратился в выбранном периоде. У вернувшегося есть более ранние обращения. Отсчёт идёт по сохранившейся истории.</p>
                <p>В заказы входят все статусы. Покупка — завершённый оплаченный заказ без возврата. Сумма берётся из подтверждённой оплаты. Повторный покупатель совершил покупку за период и имеет не менее двух покупок к концу периода.</p>
                <p>Конверсия считается по клиентам, а не по числу заявок. Сопоставляем первую заявку на звонок, подбор или установку и последующий заказ того же контакта. Если заказа нет, разделяем клиентов с открытыми заявками и тех, у кого все заявки закрыты. Это оценка по последовательности событий, прямой связи между заявкой и заказом нет.</p>
                <p>Если один клиент обращался к нескольким менеджерам, он учтён у каждого из них. Прочерк означает, что для расчёта недостаточно данных.</p>
            </details>
        </main>
    </div>
@endsection

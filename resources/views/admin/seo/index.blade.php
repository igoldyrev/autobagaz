@extends('layouts.admin')

@section('title', 'SEO')

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')

        <main class="admin-content admin-content--wide processing-table-page">
            @include('admin.partials.flash')

            <div class="page-heading">
                <div>
                    <h1>SEO</h1>
                    <p class="admin-content__lead">Отслеживайте, как посетители находят сайт и оставляют заявки, и проверяйте, какие страницы Яндекс показывает в поиске.</p>
                </div>
            </div>
            @unless ($tokenConfigured)
                <p class="alert" role="status">Для выгрузки нужно настроить токен Яндекс API на сервере.</p>
            @endunless

            <form method="POST" action="{{ route('admin.seo.refresh') }}" class="toolbar processing-filters">
                @csrf
                <label class="field">Метрика с <input type="date" name="date_from" value="{{ old('date_from', $dateFrom) }}" max="{{ $today }}" required></label>
                <label class="field">По <input type="date" name="date_to" value="{{ old('date_to', $dateTo) }}" max="{{ $today }}" required></label>
                <button class="button button--primary button--inline" type="submit">Обновить данные</button>
            </form>

            <div class="dashboard-workspace">
                <section class="dashboard-panel" aria-labelledby="seo-metrika">
                    <h2 id="seo-metrika">Яндекс Метрика</h2>
                    <p class="table-secondary">Показывает, с каких страниц начинаются визиты из поиска и сколько заявок и заказов зафиксировано в этих визитах.</p>
                    @include('admin.seo.source-status', ['source' => 'metrika'])

                    @if ($metrika !== null)
                        <p>Период с {{ $metrika['date_from'] }} по {{ $metrika['date_to'] }} · Поисковых визитов: <strong>{{ $metrika['visits'] }}</strong></p>
                        @if ($metrika['sampled'] || $metrika['truncated'])
                            <p class="table-secondary">Яндекс вернул неполную выборку. Часть входов может отсутствовать.</p>
                        @endif
                        <h3>Цели в поисковых визитах</h3>
                        <dl>
                            @foreach ($metrika['goals'] as $label => $count)
                                <div class="analytics-row"><dt>{{ $label }}</dt><dd>{{ $count ?? 'Цель не найдена' }}</dd></div>
                            @endforeach
                        </dl>
                        <h3>Основные страницы входа</h3>
                        @forelse (array_slice($metrika['landings'], 0, 10, true) as $path => $visits)
                            <div class="analytics-row"><span style="overflow-wrap: anywhere">{{ $path }}</span><strong>{{ $visits }}</strong></div>
                        @empty
                            <p>За выбранный период страниц входа из поиска нет.</p>
                        @endforelse
                    @endif
                </section>

                <section class="dashboard-panel" aria-labelledby="seo-webmaster">
                    <h2 id="seo-webmaster">Яндекс Вебмастер</h2>
                    <p class="table-secondary">Помогает проверить, какие страницы попали в поиск, прочитал ли Яндекс карту сайта и где возникли ошибки обхода.</p>
                    @include('admin.seo.source-status', ['source' => 'webmaster'])

                    @if ($webmaster !== null)
                        <dl>
                            <div class="analytics-row"><dt>Страниц в поиске</dt><dd>{{ $webmaster['searchable'] }}</dd></div>
                            <div class="analytics-row"><dt>Исключено из поиска</dt><dd>{{ $webmaster['excluded'] ?? '—' }}</dd></div>
                            <div class="analytics-row"><dt>Страниц из выборки в текущем sitemap</dt><dd>{{ $indexedInSitemap }} из {{ $webmaster['indexed_count'] }}</dd></div>
                            <div class="analytics-row"><dt>Внешних ссылок в выборке</dt><dd>{{ $webmaster['external_count'] }} из {{ $webmaster['external_total'] }}</dd></div>
                        </dl>
                        @if (! $webmaster['http_available'])
                            <p class="table-secondary">Для HTTP-версии выборка недоступна.</p>
                        @endif
                        @if ($webmaster['indexed_count'] < $webmaster['indexed_total'] || $webmaster['external_count'] < $webmaster['external_total'])
                            <p class="table-secondary">Не все доступные примеры вошли в выгрузку.</p>
                        @endif
                        <h3>Sitemap</h3>
                        @if ($webmaster['sitemap'] !== null)
                            <dl>
                                <div class="analytics-row"><dt>Последнее обращение робота</dt><dd>{{ $webmaster['sitemap']['last_access_date'] ?? '—' }}</dd></div>
                                <div class="analytics-row"><dt>URL в карте по данным Яндекса</dt><dd>{{ $webmaster['sitemap']['urls_count'] ?? '—' }}</dd></div>
                                <div class="analytics-row"><dt>Дочерние карты</dt><dd>{{ $webmaster['sitemap']['children_count'] ?? '—' }}</dd></div>
                                <div class="analytics-row"><dt>Ошибки карты</dt><dd>{{ $webmaster['sitemap']['errors_count'] ?? '—' }}</dd></div>
                            </dl>
                        @else
                            <p>Вебмастер не вернул запись для текущего sitemap.</p>
                        @endif
                        <h3>Ошибки обхода за семь полных дней</h3>
                        <dl>
                            @foreach ($webmaster['crawl_errors'] as $code => $count)
                                <div class="analytics-row"><dt>{{ $code === 'other' ? 'Прочие' : $code }}</dt><dd>{{ $count }}</dd></div>
                            @endforeach
                        </dl>
                        <details>
                            <summary>Примеры страниц в поиске</summary>
                            <ul>
                                @forelse (array_slice($webmaster['indexed'], 0, 10) as $path)
                                    <li style="overflow-wrap: anywhere">{{ $path }}</li>
                                @empty
                                    <li>Вебмастер не вернул примеров.</li>
                                @endforelse
                            </ul>
                        </details>
                        <details>
                            <summary>Страницы с внешними ссылками</summary>
                            @forelse (array_slice($webmaster['external'], 0, 10, true) as $path => $count)
                                <div class="analytics-row"><span style="overflow-wrap: anywhere">{{ $path }}</span><strong>{{ $count }}</strong></div>
                            @empty
                                <p>В выборке нет ссылок на страницы сайта.</p>
                            @endforelse
                            @if (! empty($webmaster['external_examples']))
                                <p class="table-secondary">Примеры доменов-источников и страниц назначения</p>
                                <ul>
                                    @foreach ($webmaster['external_examples'] as $example)
                                        <li style="overflow-wrap: anywhere">{{ $example['host'] }} → {{ $example['path'] }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </details>
                    @endif
                </section>
            </div>

            <section id="noindex" class="analytics-section">
                <div class="dashboard-section__heading">
                    <h2>Сверка URL под noindex</h2>
                    <span>@unless ($onlyMatches)В sitemap приложения: {{ $sitemapCount }} · Под noindex: {{ $noindexCount }} · @endunless С совпадениями: {{ $matchCount }}</span>
                </div>
                <p class="table-secondary">Помогает заметить URL под noindex, которые всё ещё получают переходы из поиска, имеют внешние ссылки или встречаются в выдаче Яндекса. Данные Вебмастера основаны на выборке.</p>
                <p>
                    <a class="button button--secondary button--inline" href="{{ route('admin.seo.index', $onlyMatches ? ['matches' => 0] : []) }}#noindex">
                        {{ $onlyMatches ? 'Открыть полный список URL' : 'Показать только совпадения' }}
                    </a>
                </p>
                @if ($branches->total() === 0)
                    <p class="empty-state">{{ $onlyMatches ? 'В доступных данных совпадений нет.' : 'В каталоге нет пустых веток.' }}</p>
                @else
                    <div class="table-wrap processing-table-wrap">
                        <table class="admin-table processing-table">
                            <thead><tr><th>Ветка</th><th>Причина</th><th>Визиты из поиска</th><th>Внешние ссылки</th><th>В выборке поиска</th></tr></thead>
                            <tbody>
                                @foreach ($branches as $row)
                                    <tr>
                                        <td data-label="Ветка"><a class="text-link" href="{{ $row['url'] }}" target="_blank" rel="noopener">{{ $row['label'] }}</a><br><span class="table-secondary">{{ $row['level'] }}</span></td>
                                        <td data-label="Причина">{{ $row['reason'] }}</td>
                                        <td data-label="Визиты из поиска">{{ $row['visits'] ?? '—' }}</td>
                                        <td data-label="Внешние ссылки">{{ $row['links'] ?? '—' }}</td>
                                        <td data-label="В выборке поиска">{{ $row['in_search'] ? 'Да' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('admin.partials.pagination', ['paginator' => $branches])
                @endif
            </section>
        </main>
    </div>
@endsection

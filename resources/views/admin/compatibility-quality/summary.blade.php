@use('App\Services\VehicleCatalogQuality')
<section aria-label="Наполнение каталога">
    <h2>Наполнение каталога</h2>
    <p class="form-description">Проверяем активные страницы раздела «Автобагажники». Отключённые записи, их потомки и марки вне раздела вынесены из проверки.</p>
    <div class="table-wrap">
        <table class="admin-table catalog-summary">
            <thead>
                <tr>
                    <th>Уровень</th>
                    @foreach (VehicleCatalogQuality::STATUSES as $status => $label)
                        <th scope="col">
                            <span class="catalog-long">{{ $label }}</span>
                            <span class="catalog-short">{{ ['visible' => 'Видны', 'hidden' => 'Скрыты', 'excluded' => 'Вне проверки'][$status] }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($summary->union(['all' => $totals]) as $level => $counts)
                    <tr>
                        <th scope="row">{{ VehicleCatalogQuality::LEVELS[$level] ?? 'Всего' }}</th>
                        @foreach (VehicleCatalogQuality::STATUSES as $status => $label)
                            <td>
                                <a class="text-link" href="{{ route('admin.compatibility.quality', ['catalog' => 1, 'level' => $level === 'all' ? null : $level, 'status' => $status]) }}">{{ $counts->get($status, 0) }}</a>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <h3>Что проверить в первую очередь ({{ $problems->sum() }})</h3>
    <p class="form-description">Если страница скрыта из-за пустых дочерних веток, здесь учитывается только причина в глубине ветки.</p>
    <div class="quality-metrics catalog-reasons">
        @foreach (VehicleCatalogQuality::PROBLEMS as $reason => $label)
            <a class="quality-metric {{ $problems->get($reason) ? 'quality-metric--warning' : '' }}" href="{{ route('admin.compatibility.quality', ['catalog' => 1, 'reason' => $reason]) }}">
                <strong>{{ $problems->get($reason, 0) }}</strong>
                <span>{{ $label }}</span>
                <span class="quality-metric__action">Открыть список →</span>
            </a>
        @endforeach
    </div>
</section>

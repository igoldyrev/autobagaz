@if (isset($report[$source]['updated_at']))
    <p class="table-secondary">Обновлено {{ \Illuminate\Support\Carbon::parse($report[$source]['updated_at'])->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</p>
@elseif (! isset($report[$source]['error']))
    <p>Первый отчёт появится после обновления данных.</p>
@endif
@if (isset($report[$source]['error']))
    <p role="status">{{ $report[$source]['error'] }} @if (isset($report[$source]['updated_at'])) Показан последний успешный отчёт. @endif</p>
@endif

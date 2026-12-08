@if ($record->archived_at)
    <p>В архиве с {{ $record->archived_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</p>
    @if (empty($record->anonymized_at))
        <form method="POST" action="{{ route($section.'.archive.destroy', $record) }}">
            @csrf
            @method('DELETE')
            <button class="button button--secondary button--inline" type="submit">Вернуть из архива</button>
        </form>
    @endif
@elseif ($record->isClosed())
    <form method="POST" action="{{ route($section.'.archive.store', $record) }}">
        @csrf
        <button class="button button--secondary button--inline" type="submit">В архив</button>
    </form>
@endif

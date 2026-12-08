@if (session('archive_errors'))
    <div class="alert alert--error" role="alert">
        <strong>Не удалось архивировать выбранные записи</strong>
        <ul>
            @foreach (session('archive_errors') as $reason)
                <li>{{ $reason }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if ($showArchiveAction)
    <form method="POST" action="{{ route($section.'.archive.preview') }}" id="archive-selected-records">
        @csrf
    </form>
@endif

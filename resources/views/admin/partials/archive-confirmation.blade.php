@extends('layouts.admin')

@section('title', $heading)

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content">
            @include('admin.partials.flash')
            <div class="page-heading"><h1>{{ $heading }}</h1></div>
            <div class="admin-card">
                <form method="POST" action="{{ route($section.'.archive.selected') }}">
                    @csrf
                    <ul>
                        @foreach ($entries as $entry)
                            <li>
                                {{ $entry['label'] }}@if ($entry['blockers'] !== []) — {{ implode(' ', $entry['blockers']) }}@endif
                                <input type="hidden" name="records[]" value="{{ $entry['id'] }}">
                            </li>
                        @endforeach
                    </ul>
                    <button class="button button--inline" type="submit">Подтвердить архивацию</button>
                    <a class="button button--secondary button--inline" href="{{ route($section.'.index') }}">Отмена</a>
                </form>
            </div>
        </main>
    </div>
@endsection

<details class="admin-help" data-help="{{ request()->route()?->getName() }}:{{ $id ?? $title }}" @isset($id) aria-labelledby="{{ $id }}" @endisset>
    <summary @isset($id) id="{{ $id }}" @endisset>
        @include('admin.partials.icon', ['icon' => 'help'])
        {{ $title }}
    </summary>
    <p>{{ $text }}</p>
    @if (! empty($items))
        <ul>
            @foreach ($items as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    @endif
</details>

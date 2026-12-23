<svg class="admin-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('home')
            <path d="M3 10 12 3l9 7v10H15v-7H9v7H3z"/>
            @break
        @case('orders')
            <rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 3h6v3H9zM9 11h6m-6 5h4"/>
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18M8 15h3"/>
            @break
        @case('phone')
            <path d="M5 3h4l2 5-3 2a15 15 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2A18 18 0 0 1 3 5a2 2 0 0 1 2-2Z"/>
            @break
        @case('box')
            <path d="m3 7 9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M7.5 4.5l9 5"/>
            @break
        @case('grid')
            <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>
            @break
        @case('stock')
            <path d="M3 21V7l9-4 9 4v14H3Zm4 0V10h10v11M7 14h10M7 17.5h10"/>
            @break
        @case('car')
            <path d="m3 11 2.5-6h13l2.5 6v8h-3v-2H6v2H3zm0 0h18M6 14h2m8 0h2"/>
            @break
        @case('chart')
            <path d="M4 4v16h16M8 16v-4m4 4V8m4 8v-6"/>
            @break
        @case('link')
            <path d="m9 15 6-6m-4-2 2-2a4.25 4.25 0 0 1 6 6l-2 2m-4 4-2 2a4.25 4.25 0 0 1-6-6l2-2"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="4"/><path d="M2 21v-1a6 5 0 0 1 6-5h2a6 5 0 0 1 6 5v1M16 4a4 4 0 0 1 0 8m2 3q4 1 4 6"/>
            @break
        @case('panel')
            <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>
            @break
        @case('external')
            <path d="M14 3h7v7m0-7L10 14M9 5H4v15h15v-5"/>
            @break
        @case('help')
            <circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 4 2c-1 .7-1.5 1-1.5 2.5M12 17h.01"/>
            @break
        @case('close')
            <path d="m6 6 12 12M6 18 18 6"/>
            @break
    @endswitch
</svg>

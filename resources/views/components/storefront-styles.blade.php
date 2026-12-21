@php($fontsUrl = 'https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700;900&family=Roboto+Slab:wght@700&display=optional')

<link rel="stylesheet" href="{{ asset('css/autobagaz.css') }}?v={{ filemtime(public_path('css/autobagaz.css')) }}">
<link rel="stylesheet" href="{{ asset('src/fa/css/font-awesome.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/home.css') }}?v={{ filemtime(public_path('css/home.css')) }}">
<link rel="stylesheet" href="{{ asset('css/catalog.css') }}?v={{ filemtime(public_path('css/catalog.css')) }}">
@if (auth()->user()?->is_admin)
    <link rel="stylesheet" href="{{ asset('css/admin-toolbar.css') }}">
@endif

<link rel="stylesheet" href="{{ $fontsUrl }}" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="{{ $fontsUrl }}"></noscript>

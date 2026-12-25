@props(['title', 'description', 'draft' => false, 'mail' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if ($draft)<meta name="robots" content="noindex">@endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('site/pages.webp') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#26262e">
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>
<a class="skip" href="#main">Skip to the content</a>
<header class="top">
    <a class="name" href="{{ route('home') }}"><x-mark tile/><span>Intelligent Page Studio</span></a>
    <nav aria-label="Main">
        <a href="{{ route('home') }}#how">How it works</a>
        <a href="{{ route('pricing') }}" @if (request()->routeIs('pricing')) aria-current="page" @endif>Pricing</a>
        <a href="{{ route('docs') }}" @if (request()->routeIs('docs')) aria-current="page" @endif>Guide</a>
        <a href="{{ route('login') }}">Sign in</a>
    </nav>
    <a class="button" href="{{ route('register') }}">Start free</a>
</header>
<main id="main">{{ $slot }}</main>
<footer class="end">
    <div class="end-top"><p>Web pages from your own data, checked by people.</p><a href="#main">Back to the top</a></div>
    @if ($mail)<a class="end-line" href="mailto:{{ $mail }}">{!! str_replace('@', '<wbr>@', e($mail)) !!}</a>
    @else<a class="end-line" href="{{ route('register') }}">Start with one row</a>@endif
    <nav class="end-links" aria-label="More">
        <span><a href="{{ route('pricing') }}">Pricing</a> <a href="{{ route('docs') }}">Guide</a> <a href="{{ route('login') }}">Sign in</a></span>
        <span><a href="{{ route('terms') }}">Terms</a> <a href="{{ route('privacy') }}">Privacy</a></span>
        <span>{{ config('studio.legal_name') ?: 'Intelligent Page Studio' }}, {{ date('Y') }}</span>
    </nav>
</footer>
</body>
</html>

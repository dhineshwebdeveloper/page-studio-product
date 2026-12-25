@props(['title'])
<x-layouts.guest :title="$title">
    <h1>{{ $title }}</h1>
    <p class="lead">{{ $slot }}</p>
    <p style="display:flex;gap:8px;flex-wrap:wrap;margin-top:24px"><a class="btn primary" href="{{ url('/dashboard') }}">Go to the overview</a><a class="btn" href="{{ url('/') }}">Home page</a></p>
</x-layouts.guest>

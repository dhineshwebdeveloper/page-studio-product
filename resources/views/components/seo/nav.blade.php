@props(["on" => null])
@php $open = \App\Models\SeoIssue::whereIn('status', ['open', 'proposed'])->count(); @endphp
<nav class="tabs no-print" aria-label="SEO">
    @foreach (['seo' => 'Problems and fixes', 'seo.advice' => 'Advisor', 'seo.keywords' => 'Searches', 'seo.ai' => 'AI answers', 'seo.plan' => 'Content plan', 'seo.maps' => 'Google Maps', 'seo.links' => 'Links', 'seo.report' => 'Report', 'seo.tools' => 'Settings'] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route) || ($on ?? null) === $route) aria-current="page" @endif>{{ $label }}@if ($route === 'seo' && $open)<span class="count num">{{ number_format($open) }}</span>@endif</a>
    @endforeach
</nav>

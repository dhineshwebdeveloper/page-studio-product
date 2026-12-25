<x-layouts.plain title="Monthly report">
    @if ($done)
        <h1>You get no more reports</h1>
        <p class="sub" style="margin-top:8px">{{ $company }} no longer sends you the monthly SEO report.</p>
    @else
        <h1>Stop the monthly report?</h1>
        <p class="sub" style="margin-top:8px">{{ $company }} sends you its SEO report on the first of each month.</p>
        <form method="post" action="{{ request()->fullUrl() }}" style="margin-top:20px">@csrf<button type="submit" class="btn primary">Stop these emails</button></form>
    @endif
</x-layouts.plain>

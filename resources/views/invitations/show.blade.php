<x-layouts.guest title="Invitation">
    <h1>Join {{ $invite->workspace->name }}</h1>
    <p class="lead">{{ $invite->inviter?->name ?? 'A team member' }} invited <b>{{ $invite->email }}</b> as {{ $invite->role->label() }}. {{ $invite->role->description() }}</p>
    @if ($accountExists)
        <a class="btn primary wide" href="{{ route('login') }}">Sign in to accept</a>
        <p class="alt">Not you? <a href="{{ route('register') }}">Create a new account</a></p>
    @else
        <a class="btn primary wide" href="{{ route('register') }}">Create account to accept</a>
        <p class="alt">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
    @endif
    <p class="hint" style="margin-top:24px">This invite works until {{ $invite->expires_at->format('j M Y') }}.</p>
</x-layouts.guest>

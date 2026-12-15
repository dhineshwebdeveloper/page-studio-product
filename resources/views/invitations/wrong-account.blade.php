<x-layouts.guest title="Invitation">
    <h1>This invite is for another email</h1>
    <p class="lead">It was sent to <b>{{ $invite->email }}</b>, and you are signed in as <b>{{ $user->email }}</b>. Sign out, then open the link again.</p>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn primary wide" type="submit">Sign out</button></form>
</x-layouts.guest>

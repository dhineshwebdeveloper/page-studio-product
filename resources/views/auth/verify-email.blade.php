<x-layouts.guest title="Check your email">
    <h1>Check your email</h1>
    <p class="lead">We sent a link to <b>{{ auth()->user()->email }}</b>. Open it to finish setting up your account.</p>
    @if (session('status') === 'verification-link-sent')<p class="notice ok" style="margin-bottom:16px">A new link is on its way.</p>@endif
    <form method="POST" action="{{ route('verification.send') }}">@csrf
        <button class="btn wide" type="submit">Send the link again</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" style="margin-top:16px">@csrf
        <button class="text-action" type="submit">Sign out</button>
    </form>
</x-layouts.guest>

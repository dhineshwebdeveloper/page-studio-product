<x-layouts.guest title="Invitation">
    <h1>{{ $expired ? 'This invite has expired' : 'This invite link does not work' }}</h1>
    <p class="lead">{{ $expired ? 'Ask the person who invited you to send a new one.' : 'It may have been used already or cancelled. Ask the person who invited you to send a new one.' }}</p>
    <a class="btn wide" href="{{ route('login') }}">Go to sign in</a>
</x-layouts.guest>

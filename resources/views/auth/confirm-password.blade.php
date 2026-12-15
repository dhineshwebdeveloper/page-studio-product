<x-layouts.guest title="Confirm password">
    <h1>Confirm your password</h1>
    <p class="lead">This is a protected change. Enter your password to continue.</p>
    <form method="POST" action="{{ route('password.confirm') }}" novalidate>@csrf
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required autofocus />
        <button class="btn primary wide" type="submit" style="margin-top:20px">Continue</button>
    </form>
</x-layouts.guest>

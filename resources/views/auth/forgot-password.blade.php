<x-layouts.guest title="Reset password">
    <h1>Reset your password</h1>
    <p class="lead">We will email you a link to choose a new one.</p>
    @if (session('status'))<p class="notice ok" style="margin-bottom:16px">{{ session('status') }}</p>@endif
    @if (\App\Support\Mailing::isOff())<p class="notice" style="margin-bottom:16px">Email is not set up on this server yet, so no link can arrive. Ask the person who runs it.</p>@endif
    <form method="POST" action="{{ route('password.email') }}" novalidate>@csrf
        <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <button class="btn primary wide" type="submit" style="margin-top:20px">Email me a reset link</button>
    </form>
    <p class="alt"><a href="{{ route('login') }}">Back to sign in</a></p>
</x-layouts.guest>

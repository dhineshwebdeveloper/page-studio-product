<x-layouts.guest title="Sign in">
    <h1>Sign in</h1>
    <p class="lead">To your Intelligent Page Studio workspace.</p>
    @if (session('status'))<p class="notice ok" style="margin-bottom:16px">{{ session('status') }}</p>@endif
    <form method="POST" action="{{ route('login') }}" novalidate>@csrf
        <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
        <div style="display:flex;justify-content:space-between;align-items:center;margin:16px 0 20px">
            <label class="check"><input type="checkbox" name="remember" value="1"> <span>Keep me signed in</span></label>
            <a href="{{ route('password.request') }}" class="text-action">Forgot password?</a>
        </div>
        <button class="btn primary wide" type="submit">Sign in</button>
    </form>
    <p class="alt">New here? <a href="{{ route('register') }}">Create an account</a></p>
</x-layouts.guest>

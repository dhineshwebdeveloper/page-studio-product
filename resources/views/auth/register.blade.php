<x-layouts.guest title="Create account">
    @if ($invite && $invite->workspace)
        <h1>Join {{ $invite->workspace->name }}</h1>
        <p class="lead">Create your account to accept the invite as {{ $invite->role->label() }}.</p>
    @else
        <h1>Create your account</h1>
        <p class="lead">Free for the first 3 months. You set up your company workspace next.</p>
    @endif
    <form method="POST" action="{{ route('register') }}" novalidate>@csrf
        <x-field name="name" label="Your name" autocomplete="name" required autofocus />
        @unless ($invite)
            <x-field name="company" label="Company name" autocomplete="organization" hint="Your workspace is named after it. You can change it later." required />
        @endunless
        <x-field name="email" label="Work email" type="email" autocomplete="email" :value="$invite?->email" required />
        <x-field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
        <x-field name="password_confirmation" label="Repeat password" type="password" autocomplete="new-password" required />
        <div class="field" style="margin-top:16px">
            <label class="check" style="font-weight:400"><input type="checkbox" name="terms" value="1" @checked(old('terms'))> <span>I accept the <a href="{{ route('terms') }}" target="_blank" style="text-decoration:underline">terms of service</a> and the <a href="{{ route('privacy') }}" target="_blank" style="text-decoration:underline">privacy policy</a>.</span></label>
            @error('terms')<p class="error">{{ $message }}</p>@enderror
        </div>
        <button class="btn primary wide" type="submit" style="margin-top:20px">Create account</button>
    </form>
    <p class="alt">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
</x-layouts.guest>

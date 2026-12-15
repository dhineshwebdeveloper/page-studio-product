<x-layouts.guest title="New password">
    <h1>Choose a new password</h1>
    <p class="lead">For {{ $request->email }}.</p>
    <form method="POST" action="{{ route('password.update') }}" novalidate>@csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <input type="hidden" name="email" value="{{ old('email', $request->email) }}">
        @error('email')<p class="error" style="margin-bottom:12px">{{ $message }}</p>@enderror
        <x-field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters." required autofocus />
        <x-field name="password_confirmation" label="Repeat password" type="password" autocomplete="new-password" required />
        <button class="btn primary wide" type="submit" style="margin-top:20px">Save password</button>
    </form>
</x-layouts.guest>

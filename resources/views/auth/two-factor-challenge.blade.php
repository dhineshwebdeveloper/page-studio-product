<x-layouts.guest title="2-step sign in">
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <h1>2-step sign in</h1>
        <p class="lead" x-show="!recovery">Enter the 6-digit code from your authenticator app.</p>
        <p class="lead" x-show="recovery" x-cloak>Enter one of your saved recovery codes.</p>
        <form method="POST" action="{{ url('/two-factor-challenge') }}" novalidate>@csrf
            <div x-show="!recovery"><x-field name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" autofocus /></div>
            <div x-show="recovery" x-cloak><x-field name="recovery_code" label="Recovery code" autocomplete="off" /></div>
            <button class="btn primary wide" type="submit" style="margin-top:20px">Sign in</button>
        </form>
        <p class="alt">
            <button type="button" class="text-action" x-show="!recovery" @click="recovery = true">Use a recovery code instead</button>
            <button type="button" class="text-action" x-show="recovery" x-cloak @click="recovery = false">Use the app code instead</button>
        </p>
    </div>
</x-layouts.guest>

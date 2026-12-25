@php
    // On a developer's computer without a mail service the link only lands in the log. Never on a server.
    $noMail = app()->environment('local') && config('mail.default') === 'log';
@endphp
<x-layouts.guest :title="$noMail ? 'Confirm your email' : 'Check your email'">
@if ($noMail)
    <h1>Confirm your email</h1>
    <p class="lead">This computer has no mail service yet, so no email was sent to <b>{{ auth()->user()->email }}</b>. You can confirm the address here.</p>
    <a class="btn primary wide" href="{{ URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => auth()->id(), 'hash' => sha1(auth()->user()->getEmailForVerification())]) }}">Confirm and continue</a>
    <p class="hint" style="margin-top:16px">To send real emails, fill in the MAIL lines in the .env file.</p>
@else
    <h1>Check your email</h1>
    <p class="lead">We sent a link to <b>{{ auth()->user()->email }}</b>. Open it to finish setting up your account.</p>
    @if (session('status') === 'verification-link-sent')<p class="notice ok" style="margin-bottom:16px">A new link is on its way.</p>@endif
    <form method="POST" action="{{ route('verification.send') }}">@csrf
        <button class="btn wide" type="submit">Send the link again</button>
    </form>
@endif
    <form method="POST" action="{{ route('logout') }}" style="margin-top:16px">@csrf
        <button class="text-action" type="submit">Sign out</button>
    </form>
</x-layouts.guest>

<x-layouts.app title="Your profile">
    @php
        $user = auth()->user();
        $pe = $errors->getBag('updateProfileInformation');
        $pw = $errors->getBag('updatePassword');
        $tf = $errors->getBag('confirmTwoFactorAuthentication');
        $status = session('status');
        $twoFactorOn = $user->two_factor_secret && $user->two_factor_confirmed_at;
        $twoFactorPending = $user->two_factor_secret && ! $user->two_factor_confirmed_at;
    @endphp
    <div class="title-row"><div><h1>Your profile</h1><p class="sub">Your account works across every workspace you are in.</p></div></div>

    <div class="settings-row">
        <div><h2>Name and email</h2><p class="desc">If you change your email, we send a link to the new address to confirm it. For that we ask for your password.</p></div>
        <form class="settings-panel" method="POST" action="{{ route('user-profile-information.update') }}">@csrf @method('PUT')
            @if ($status === 'profile-information-updated')<p class="notice ok" style="margin-bottom:16px">Saved.</p>@endif
            <div class="field"><label for="p-name">Name</label><input id="p-name" class="input" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" @if($pe->has('name')) aria-invalid="true" @endif>@if($pe->has('name'))<p class="error">{{ $pe->first('name') }}</p>@endif</div>
            <div class="field"><label for="p-email">Email</label><input id="p-email" class="input" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" @if($pe->has('email')) aria-invalid="true" @endif>@if($pe->has('email'))<p class="error">{{ $pe->first('email') }}</p>@endif</div>
            <div class="field" x-data="{ same: true }" x-init="$root.closest('form').email.addEventListener('input', (e) => same = e.target.value.trim() === e.target.defaultValue)" @if (! $pe->has('current_password') && old('email', $user->email) === $user->email) x-show="! same" x-cloak @endif><label for="p-pw">Your password</label><input id="p-pw" class="input" type="password" name="current_password" autocomplete="current-password" @if($pe->has('current_password')) aria-invalid="true" @endif>@if($pe->has('current_password'))<p class="error">{{ $pe->first('current_password') }}</p>@endif</div>
            <div class="actions"><button class="btn primary" type="submit">Save</button></div>
        </form>
    </div>

    <div class="settings-row">
        <div><h2>Password</h2><p class="desc">Use at least 8 characters. A password manager helps.</p></div>
        <form class="settings-panel" method="POST" action="{{ route('user-password.update') }}">@csrf @method('PUT')
            @if ($status === 'password-updated')<p class="notice ok" style="margin-bottom:16px">Password changed.</p>@endif
            <div class="field"><label for="pw-cur">Current password</label><input id="pw-cur" class="input" type="password" name="current_password" autocomplete="current-password" @if($pw->has('current_password')) aria-invalid="true" @endif>@if($pw->has('current_password'))<p class="error">{{ $pw->first('current_password') }}</p>@endif</div>
            <div class="field"><label for="pw-new">New password</label><input id="pw-new" class="input" type="password" name="password" autocomplete="new-password" @if($pw->has('password')) aria-invalid="true" @endif>@if($pw->has('password'))<p class="error">{{ $pw->first('password') }}</p>@endif</div>
            <div class="field"><label for="pw-rep">Repeat new password</label><input id="pw-rep" class="input" type="password" name="password_confirmation" autocomplete="new-password"></div>
            <div class="actions"><button class="btn primary" type="submit">Change password</button></div>
        </form>
    </div>

    <div class="settings-row">
        <div>
            <h2>2-step sign in @if($twoFactorOn)<span class="pill pos" style="margin-left:8px;vertical-align:2px">On</span>@else<span class="pill" style="margin-left:8px;vertical-align:2px">Off</span>@endif</h2>
            <p class="desc">After your password, enter a code from an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.</p>
        </div>
        <div class="settings-panel">
            @if ($twoFactorPending)
                <p style="font-weight:500">Scan this code with your authenticator app</p>
                <div style="margin:12px 0;width:192px;padding:8px;background:#fff;border:1px solid var(--border);border-radius:8px">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <p class="hint">Or type this key: <span class="mono">{{ decrypt($user->two_factor_secret) }}</span></p>
                <form method="POST" action="{{ url('/user/confirmed-two-factor-authentication') }}" style="margin-top:16px">@csrf
                    <div class="field"><label for="tf-code">6-digit code from the app</label><input id="tf-code" class="input" name="code" inputmode="numeric" autocomplete="one-time-code" style="max-width:200px" @if($tf->has('code')) aria-invalid="true" @endif>@if($tf->has('code'))<p class="error">{{ $tf->first('code') }}</p>@endif</div>
                    <div class="actions"><button class="btn primary" type="submit">Turn on</button></div>
                </form>
            @elseif ($twoFactorOn)
                @if (in_array($status, ['two-factor-authentication-confirmed', 'recovery-codes-generated']))
                    <p style="font-weight:500">Save these recovery codes</p>
                    <p class="hint" style="margin-top:4px">Each one signs you in once if you lose your phone. Keep them somewhere safe; they are not shown again.</p>
                    <ul class="mono" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px 16px;margin:12px 0;padding:12px;background:#fff;border:1px solid var(--border);border-radius:8px;list-style:none">
                        @foreach ($user->recoveryCodes() as $c)<li>{{ $c }}</li>@endforeach
                    </ul>
                @else
                    <p>2-step sign in is on for your account.</p>
                @endif
                <div class="actions">
                    <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}">@csrf<button class="btn" type="submit">New recovery codes</button></form>
                    <form method="POST" action="{{ url('/user/two-factor-authentication') }}">@csrf @method('DELETE')<button class="btn danger" type="submit">Turn off</button></form>
                </div>
            @else
                <p>Not set up yet.</p>
                <form method="POST" action="{{ url('/user/two-factor-authentication') }}" class="actions">@csrf<button class="btn primary" type="submit">Set up 2-step sign in</button></form>
            @endif
        </div>
    </div>

    @php $da = $errors->getBag('deleteAccount'); @endphp
    <div class="settings-row">
        <div><h2>Delete account</h2><p class="desc">Your name, email and sign-in are erased at once. Pages you wrote for a company stay with that company.</p></div>
        <form class="settings-panel" method="POST" action="{{ route('profile.delete') }}">@csrf @method('DELETE')
            <div class="field"><label for="da-pw">Your password</label><input id="da-pw" class="input" type="password" name="password" autocomplete="current-password" @if($da->has('password')) aria-invalid="true" @endif>@if($da->has('password'))<p class="error">{{ $da->first('password') }}</p>@endif</div>
            <div class="actions"><button class="btn danger" type="submit">Delete my account</button></div>
        </form>
    </div>
</x-layouts.app>

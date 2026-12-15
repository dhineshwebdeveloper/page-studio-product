<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvitationController extends Controller
{
    /**
     * The link in the invite email. Guests see "create account / sign in" (the token waits in the session);
     * a signed-in user with the invited email joins straight away.
     */
    public function show(Request $request, string $token)
    {
        $invite = WorkspaceInvitation::with('workspace', 'inviter')->where('token_hash', WorkspaceInvitation::hashToken($token))->first();

        if (! $invite || ! $invite->workspace || $invite->isExpired()) {
            $request->session()->forget('invitation_token');

            return response()->view('invitations.invalid', ['expired' => (bool) $invite], 410);
        }

        $user = $request->user();
        if (! $user) {
            $request->session()->put('invitation_token', $token);
            $request->session()->put('url.intended', route('invitations.show', $token));

            return view('invitations.show', ['invite' => $invite, 'accountExists' => \App\Models\User::where('email', $invite->email)->exists()]);
        }

        if (mb_strtolower($user->email) !== mb_strtolower($invite->email)) {
            return response()->view('invitations.wrong-account', ['invite' => $invite, 'user' => $user], 403);
        }

        DB::transaction(function () use ($invite, $user) {
            $workspace = $invite->workspace;
            if (! $workspace->hasMember($user)) {
                $workspace->members()->attach($user->id, ['role' => $invite->role->value]);
            }
            // The invite link reached this inbox, so the address is proven.
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }
            $user->switchWorkspace($workspace);
            ActivityLog::record('team.joined', "{$user->name} joined as {$invite->role->label()}", ['email' => $user->email], $workspace, $user);
            $invite->delete();
        });

        $request->session()->forget('invitation_token');

        return redirect()->route('dashboard')->with('status', "Welcome to {$invite->workspace->name}.");
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Deleting one's own account. What the person wrote for a company stays with that company. */
class AccountController extends Controller
{
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('deleteAccount', ['password' => ['required', 'current_password']], ['password.current_password' => 'This is not your password.']);
        $user = $request->user();
        if ($owned = Workspace::where('owner_id', $user->id)->orderBy('name')->pluck('name')->implode(', ')) {
            return back()->withErrors(['password' => "You own $owned. Delete it, or make someone else the owner under Team, first."], 'deleteAccount');
        }
        Auth::logout();
        DB::transaction(function () use ($user) {
            Workspace::onlyTrashed()->where('owner_id', $user->id)->get()->each->forceDelete();
            User::findOrFail($user->id)->delete();
        });
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your account was deleted.');
    }
}

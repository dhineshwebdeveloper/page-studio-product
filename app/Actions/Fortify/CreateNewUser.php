<?php

namespace App\Actions\Fortify;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Sign-up: creates the user and their company workspace (they become its owner).
 * Someone who came from a team invite skips the company: they join the inviting workspace instead.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $invited = $this->pendingInvitation();

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'company' => [$invited ? 'nullable' : 'required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'company.required' => 'Please enter your company name.',
            'terms.accepted' => 'Please accept the terms to continue.',
        ])->validate();

        return DB::transaction(function () use ($input, $invited) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);

            if (! $invited) {
                $workspace = Workspace::createFor($user, trim($input['company']));
                ActivityLog::record('workspace.created', "Created the workspace {$workspace->name}", [], $workspace, $user);
            }

            return $user;
        });
    }

    private function pendingInvitation(): ?WorkspaceInvitation
    {
        $token = session('invitation_token');
        $invite = $token ? WorkspaceInvitation::findByToken($token) : null;

        return $invite && ! $invite->isExpired() ? $invite : null;
    }
}

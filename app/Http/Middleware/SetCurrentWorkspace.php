<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the signed-in user's workspace for this request.
 * Uses the saved current workspace if the user is still a member, else their first workspace,
 * else sends them to create one.
 */
class SetCurrentWorkspace
{
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $workspaces = $user->workspaces()->get();

        $workspace = $workspaces->firstWhere('id', $user->current_workspace_id) ?? $workspaces->first();
        if (! $workspace) {
            // The own account can be changed and deleted without a company too.
            return $request->routeIs('profile', 'profile.delete') ? $next($request) : redirect()->route('workspaces.create');
        }
        if ($workspace->id !== $user->current_workspace_id) {
            $user->forceFill(['current_workspace_id' => $workspace->id])->save();
        }

        $this->current->set($workspace, Role::from($workspace->pivot->role));
        view()->share('currentWorkspace', $workspace);
        view()->share('userWorkspaces', $workspaces);

        return $next($request);
    }
}

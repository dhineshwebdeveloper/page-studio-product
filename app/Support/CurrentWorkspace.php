<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Workspace;
use RuntimeException;

/**
 * Holds the workspace (company) the current request or job works for.
 * Every workspace-owned model is filtered by it, so one company never sees another's data.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    /** The signed-in user's role in this workspace (null for jobs and commands). */
    private ?Role $role = null;

    public function set(?Workspace $workspace, ?Role $role = null): void
    {
        $this->workspace = $workspace;
        $this->role = $workspace ? $role : null;
    }

    public function role(): ?Role
    {
        return $this->role;
    }

    public function get(): ?Workspace
    {
        return $this->workspace;
    }

    public function id(): ?int
    {
        return $this->workspace?->id;
    }

    public function require(): Workspace
    {
        return $this->workspace ?? throw new RuntimeException('No current workspace is set.');
    }

    /** Run code (a queued job, a command) as one workspace, then restore the previous one. */
    public function run(Workspace $workspace, callable $callback): mixed
    {
        $previous = $this->workspace;
        $this->workspace = $workspace;
        try {
            return $callback($workspace);
        } finally {
            $this->workspace = $previous;
        }
    }
}

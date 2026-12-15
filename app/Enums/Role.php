<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Viewer = 'viewer';

    /** What each role may do inside its workspace. */
    private const ABILITIES = [
        'owner' => ['workspace.view', 'pages.edit', 'pages.publish', 'team.manage', 'workspace.manage', 'billing.manage', 'workspace.delete'],
        'admin' => ['workspace.view', 'pages.edit', 'pages.publish', 'team.manage', 'workspace.manage'],
        'editor' => ['workspace.view', 'pages.edit'],
        'viewer' => ['workspace.view'],
    ];

    /** @return list<string> */
    public static function abilities(): array
    {
        return self::ABILITIES['owner'];
    }

    public function can(string $ability): bool
    {
        return in_array($ability, self::ABILITIES[$this->value], true);
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full access, billing and deleting the workspace.',
            self::Admin => 'Manages team, settings, pages and publishing.',
            self::Editor => 'Creates and edits pages. Cannot publish.',
            self::Viewer => 'Can only look.',
        };
    }

    /** Roles that can be given through invites or role changes (one owner per workspace). @return list<self> */
    public static function assignable(): array
    {
        return [self::Admin, self::Editor, self::Viewer];
    }
}

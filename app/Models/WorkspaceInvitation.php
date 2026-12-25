<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Not filtered by the current workspace: an invite is opened by someone who is not a member yet.
 * Only the hash of the token is stored; the plain token is in the email link only.
 */
class WorkspaceInvitation extends Model
{
    public const DAYS_VALID = 7;

    /** Known only in the moment the invite is made. */
    public ?string $plainToken = null;

    protected $fillable = ['email', 'role'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'expires_at' => 'datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Sets a fresh token + expiry and returns the plain token (shown once, in the email). */
    public function refreshToken(): string
    {
        $token = Str::random(48);
        $this->token_hash = self::hashToken($token);
        $this->expires_at = now()->addDays(self::DAYS_VALID);

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', self::hashToken($token))->first();
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}

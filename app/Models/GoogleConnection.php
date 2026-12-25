<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A company's access to its Google results: Search Console, PageSpeed and Google Maps. One per workspace. */
class GoogleConnection extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['client_email', 'private_key', 'properties', 'property', 'speed_key', 'places_key', 'ai', 'synced_at', 'last_error'];

    protected $attributes = ['client_email' => null, 'private_key' => null, 'properties' => null, 'property' => null, 'speed_key' => null, 'places_key' => null, 'ai' => null, 'synced_at' => null, 'last_error' => null];

    protected $hidden = ['private_key', 'speed_key', 'places_key'];

    protected function casts(): array
    {
        return ['private_key' => 'encrypted', 'speed_key' => 'encrypted', 'places_key' => 'encrypted', 'properties' => 'array', 'ai' => 'array', 'synced_at' => 'datetime'];
    }
}

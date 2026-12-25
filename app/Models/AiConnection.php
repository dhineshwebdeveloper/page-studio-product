<?php

namespace App\Models;

use App\Ai\AiProvider;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A company's own key for one AI provider. The key is stored encrypted and never shown again in full. */
class AiConnection extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['provider', 'label', 'base_url', 'api_key', 'model', 'models', 'is_default'];

    protected $attributes = ['label' => '', 'base_url' => null];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'models' => 'array', 'is_default' => 'boolean'];
    }

    /** The connection pages are written with. */
    public static function active(): ?self
    {
        return static::orderByDesc('is_default')->orderBy('id')->first();
    }

    public function client(): AiProvider
    {
        return AiProvider::for($this->provider, $this->label, $this->base_url);
    }

    public function keyEnding(): string
    {
        return $this->api_key === '' ? 'No key' : 'Key …'.substr($this->api_key, -4);
    }
}

<?php

namespace App\Providers;

use App\Enums\Role;
use App\Http\Middleware\SetCurrentWorkspace;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\KeepsWorkspace;
use App\Support\Running;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // PHP on Windows ships without a certificate list for curl: use the one Windows keeps.
        if (PHP_OS_FAMILY === 'Windows' && ! ini_get('curl.cainfo') && ! ini_get('openssl.cafile') && defined('CURLSSLOPT_NATIVE_CA')) {
            Http::globalOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        // Livewire button clicks must run with the same workspace as the page.
        Livewire::addPersistentMiddleware([SetCurrentWorkspace::class]);

        Queue::looping(fn () => Running::worker());
        Queue::before(fn () => app()->runningInConsole() && Running::worker(700));

        Livewire::componentHook(KeepsWorkspace::class);

        // Names that people typed go into emails as text, never as links.
        Markdown::withSecuredEncoding();

        // Every ability is checked against the user's role in the CURRENT workspace.
        foreach (Role::abilities() as $ability) {
            Gate::define($ability, fn (User $user) => (bool) app(CurrentWorkspace::class)->role()?->can($ability));
        }
    }
}

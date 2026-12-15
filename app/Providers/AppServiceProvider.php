<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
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

        // Livewire button clicks must run with the same workspace as the page.
        Livewire::addPersistentMiddleware([\App\Http\Middleware\SetCurrentWorkspace::class]);

        // Every ability is checked against the user's role in the CURRENT workspace.
        foreach (Role::abilities() as $ability) {
            Gate::define($ability, fn (User $user) => (bool) app(CurrentWorkspace::class)->role()?->can($ability));
        }
    }
}

<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // The Administrator role may do everything.
        Gate::before(fn (User $user) => $user->isAdmin() ? true : null);
        // the old module switches (sales.view, money.manage ...) follow the screen permissions (App\Support\Access)
        Gate::before(fn (User $user, string $ability) => \App\Support\Access::legacy($user, $ability));
    }
}

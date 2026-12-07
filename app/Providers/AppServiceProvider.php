<?php

namespace App\Providers;

use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Role;
use App\Models\User;
use App\Policies\ItemPolicy;
use App\Policies\MaterialRequestPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(MaterialRequest::class, MaterialRequestPolicy::class);

        Gate::before(function (User $user): ?bool {
            if (! $user->is_active) {
                return false;
            }

            if ($user->isAdmin()) {
                return true;
            }

            return null;
        });

        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        Gate::define('view-catalog', fn (User $user): bool => $user->hasRole([
            Role::SLUG_ADMIN,
            Role::SLUG_STAFF,
            Role::SLUG_CREW_LEAD,
        ]));

        Gate::define('manage-catalog', fn (User $user): bool => $user->hasRole([
            Role::SLUG_ADMIN,
            Role::SLUG_STAFF,
        ]));

        Gate::define('manage-stock', fn (User $user): bool => $user->hasRole([
            Role::SLUG_ADMIN,
            Role::SLUG_STAFF,
        ]));

        Gate::define('create-material-request', fn (User $user): bool => $user->hasRole([
            Role::SLUG_ADMIN,
            Role::SLUG_CREW_LEAD,
        ]));

        Gate::define('access-module', function (User $user, array $module): bool {
            $allowedRoles = $module['roles'] ?? [];

            return $user->hasRole($allowedRoles);
        });
    }
}

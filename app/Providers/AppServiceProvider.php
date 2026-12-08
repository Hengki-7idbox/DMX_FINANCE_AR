<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PageRegistry;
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
        // super_admin selalu lolos semua pengecekan @can / Gate.
        Gate::before(function (?User $user) {
            return $user && $user->isSuperAdmin() ? true : null;
        });

        foreach (PageRegistry::permissions() as $permission) {
            Gate::define($permission, function (User $user) use ($permission) {
                return $user->hasPageAccess($permission);
            });
        }
    }
}

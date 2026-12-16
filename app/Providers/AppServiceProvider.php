<?php

namespace App\Providers;

use App\Support\LegacyAdminAliases;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        LegacyAdminAliases::register();
        $this->app->bind(\Ladmin\Middleware\LogOperation::class, \App\Http\Middleware\RecordAdminOperation::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

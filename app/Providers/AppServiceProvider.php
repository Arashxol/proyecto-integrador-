<?php

namespace App\Providers;

use App\Models\Muestra;
use App\Models\OrdenAnalisis;
use App\Models\Resultado;
use App\Observers\PriorizacionObserver;
use Illuminate\Pagination\Paginator;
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
        Muestra::observe(PriorizacionObserver::class);
        OrdenAnalisis::observe(PriorizacionObserver::class);
        Resultado::observe(PriorizacionObserver::class);
    }
}

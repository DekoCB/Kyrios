<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Conexión a MySQL con reintentos ante saturación pasajera del hosting compartido
        $this->app->bind('db.connector.mysql', fn () => new \App\Database\ReintentaMySqlConnector());
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Paginador común: total, filas por página e «ir a»
        Paginator::defaultView('vendor.pagination.kyrios');
    }
}

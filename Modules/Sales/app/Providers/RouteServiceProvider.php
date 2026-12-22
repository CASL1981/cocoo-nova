<?php

namespace Modules\Sales\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

/** Rutas web del módulo de Ventas (sin API por ahora). */
class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Sales';

    public function map(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }
}

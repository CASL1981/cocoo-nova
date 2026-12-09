<?php

namespace Modules\Administrative\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Carga las rutas del módulo Administrativo (routes/web.php y routes/api.php). Los middleware de autenticación y
 * permisos (auth, ensure.active, module.permission…) se aplican dentro de cada archivo de rutas.
 */
class RouteServiceProvider extends ServiceProvider
{
    /** Nombre del módulo para resolver la ruta de sus archivos con module_path(). */
    protected string $name = 'Administrative';

    /**
     * Se ejecuta antes de registrar las rutas: aquí irían enlaces de modelos o patrones de parámetros (hoy ninguno).
     */
    public function boot(): void
    {
        parent::boot();
    }

    /**
     * Registra las rutas del módulo: primero las de API y luego las web.
     */
    public function map(): void
    {
        $this->mapApiRoutes();
        $this->mapWebRoutes();
    }

    /**
     * Rutas web: grupo de middleware "web" (sesión, protección CSRF, cookies cifradas).
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }

    /**
     * Rutas de API: middleware "api" (sin estado), URL con prefijo /api y nombres con prefijo "api.".
     */
    protected function mapApiRoutes(): void
    {
        Route::middleware('api')->prefix('api')->name('api.')->group(module_path($this->name, '/routes/api.php'));
    }
}

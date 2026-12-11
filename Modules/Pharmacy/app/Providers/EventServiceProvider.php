<?php

namespace Modules\Pharmacy\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

/**
 * Eventos del módulo Farmacia. Hoy no tiene listeners propios ($listen vacío); queda el
 * descubrimiento automático activo para cuando se agreguen.
 */
class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Vacío a propósito: evita que el módulo registre otra vez el listener de verificación
     * de correo, que ya registra la aplicación.
     */
    protected function configureEmailVerification(): void {}
}

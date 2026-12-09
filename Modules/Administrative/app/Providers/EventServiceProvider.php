<?php

namespace Modules\Administrative\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

/**
 * Eventos del módulo Administrativo (generado por nwidart). Hoy no registra escuchas: los avisos se envían de forma
 * síncrona desde las Actions (RequisitionNotices, PurchaseOrderNotices).
 */
class EventServiceProvider extends ServiceProvider
{
    /**
     * Eventos y sus escuchas registrados a mano (vacío: el módulo no tiene escuchas propios).
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [];

    /**
     * Activa el descubrimiento automático de escuchas del módulo (valor por defecto de la plantilla de nwidart).
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Se deja vacío a propósito: la verificación de correo ya la configura la aplicación principal y repetirla
     * aquí registraría el escucha dos veces.
     */
    protected function configureEmailVerification(): void {}
}

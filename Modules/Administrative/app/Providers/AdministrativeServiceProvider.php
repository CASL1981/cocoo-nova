<?php

namespace Modules\Administrative\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Policies\ArticlePolicy;
use Modules\Administrative\App\Policies\KardexMovementPolicy;
use Modules\Administrative\App\Policies\PeriodPolicy;
use Modules\Administrative\App\Policies\PriceListItemPolicy;
use Modules\Administrative\App\Policies\PriceListPolicy;
use Modules\Administrative\App\Policies\PurchaseOrderPolicy;
use Modules\Administrative\App\Policies\RequisitionPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Módulo Administrativo: proveedores administrativos y, más adelante, requisiciones de
 * aseo, papelería y cafetería, kardex y órdenes de compra (doc/especificacion-modulo-administrativo.md).
 */
class AdministrativeServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Administrative';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'administrative';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Páginas (pages.*) y componentes de clase del módulo.
        Livewire::addNamespace(
            namespace: 'administrative',
            classNamespace: 'Modules\\Administrative\\App\\Livewire',
            classPath: module_path('Administrative', 'app/Livewire'),
            classViewPath: module_path('Administrative', 'resources/views/livewire'),
        );

        // Registro explícito: el descubrimiento automático de Policies no cubre el namespace del módulo.
        Gate::policy(Article::class, ArticlePolicy::class);
        Gate::policy(KardexMovement::class, KardexMovementPolicy::class);
        Gate::policy(PriceList::class, PriceListPolicy::class);
        Gate::policy(PriceListItem::class, PriceListItemPolicy::class);
        Gate::policy(Period::class, PeriodPolicy::class);
        Gate::policy(Requisition::class, RequisitionPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);

        // Habilidad sin modelo para "puede hacer requisiciones" (can_request_supplies): la usa la guía de usuario.
        Gate::define('request-supplies', fn (User $user): bool => (new RequisitionPolicy)->createOwn($user));

        // Bandeja "Revisar requisiciones": director o reemplazo vigente de algún proceso (menú y guía).
        Gate::define('review-requisitions', fn (User $user): bool => (new RequisitionPolicy)->reviewAny($user));
    }
}

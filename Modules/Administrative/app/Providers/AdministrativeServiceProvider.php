<?php

namespace Modules\Administrative\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Modules\Administrative\App\Models\KardexMovement;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\Reevaluation;
use Modules\Administrative\App\Models\ReevaluationCriterion;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Policies\ArticlePolicy;
use Modules\Administrative\App\Policies\EvaluationCriterionPolicy;
use Modules\Administrative\App\Policies\KardexMovementPolicy;
use Modules\Administrative\App\Policies\PeriodPolicy;
use Modules\Administrative\App\Policies\PriceListItemPolicy;
use Modules\Administrative\App\Policies\PriceListPolicy;
use Modules\Administrative\App\Policies\PurchaseOrderPolicy;
use Modules\Administrative\App\Policies\ReevaluationCriterionPolicy;
use Modules\Administrative\App\Policies\ReevaluationPolicy;
use Modules\Administrative\App\Policies\RequisitionPolicy;
use Modules\Administrative\App\Support\RequisitionReviewRules;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Módulo Administrativo (doc/especificacion-modulo-administrativo.md): proveedores administrativos, evaluación y
 * reevaluación de proveedores, artículos, kardex, listas de precios, períodos, requisiciones de aseo, papelería y
 * cafetería (revisión, gestión y entregas) y órdenes de compra.
 *
 * Registra el namespace Livewire del módulo, las Policies de sus modelos y las habilidades sin modelo que usan el
 * menú, la guía de usuario y las preferencias de correo.
 */
class AdministrativeServiceProvider extends ModuleServiceProvider
{
    /**
     * Nombre del módulo (carpeta Modules/Administrative); lo usa nwidart para resolver rutas y recursos.
     */
    protected string $name = 'Administrative';

    /**
     * Nombre en minúscula: prefijo de vistas, traducciones y configuración (ej. administrative::pages.*).
     */
    protected string $nameLower = 'administrative';

    /**
     * Proveedores adicionales que registra el módulo (eventos y rutas).
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /** Arranque del módulo: namespace Livewire, Policies y habilidades del Gate (después de parent::boot()). */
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
        Gate::policy(EvaluationCriterion::class, EvaluationCriterionPolicy::class);
        Gate::policy(ReevaluationCriterion::class, ReevaluationCriterionPolicy::class);
        Gate::policy(Reevaluation::class, ReevaluationPolicy::class);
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

        // Perfil "Administrativa" de las preferencias de correo (App\Enums\MailAudience): quien recibe los avisos de gestión.
        Gate::define('receive-requisition-manager-notices', fn (User $user): bool => app(RequisitionReviewRules::class)->isManager($user));
    }
}

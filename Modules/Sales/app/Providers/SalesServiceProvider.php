<?php

namespace Modules\Sales\Providers;

use App\Models\Process;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Sales\App\Enums\CustomerApprover;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Policies\CustomerPolicy;
use Modules\Sales\App\Support\CustomerApprovalRules;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Módulo de Ventas: clientes y su formato de vinculación y actualización (FO-300-14 natural, FO-300-36 jurídica).
 */
class SalesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Sales';

    protected string $nameLower = 'sales';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Páginas (pages.*) y componentes de clase del módulo.
        Livewire::addNamespace(
            namespace: 'sales',
            classNamespace: 'Modules\\Sales\\App\\Livewire',
            classPath: module_path('Sales', 'app/Livewire'),
            classViewPath: module_path('Sales', 'resources/views/livewire'),
        );

        // Registro explícito: el descubrimiento automático de Policies no cubre el namespace del módulo.
        Gate::policy(Customer::class, CustomerPolicy::class);

        // Perfil "Clientes" de Mi cuenta → Notificaciones (MailAudience::CustomerManager): quien registra o procesa
        // clientes, el oficial de cumplimiento y quien aprueba por la Dirección Comercial o la Gerencia.
        Gate::define('manage-customers', fn (User $user): bool => $user->canAny(['customers-update', 'customers-process'])
            || app(CustomerApprovalRules::class)->isComplianceOfficer($user)
            || collect(CustomerApprover::cases())->contains(fn (CustomerApprover $approver): bool => (bool) Process::named($approver->processName())?->isApprover($user)));
    }
}

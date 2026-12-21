<?php

namespace App\Providers;

use App\Enums\ProviderScope;
use App\Models\ProviderLinkage;
use App\Models\Role;
use App\Models\User;
use App\Observers\UserObserver;
use App\Support\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Sin registros propios.
     */
    public function register(): void
    {
        //
    }

    /**
     * Configuración global de la aplicación (se ejecuta en cada petición y comando).
     */
    public function boot(): void
    {
        // Sincroniza role_id con los roles de Spatie (ver UserObserver).
        User::observe(UserObserver::class);

        $this->configureDefaults();

        // Perfil "Proveedores" de Mi cuenta → Notificaciones (MailAudience::ProviderManager): editar proveedores de algún proceso.
        Gate::define('manage-providers', fn (User $user): bool => collect(ProviderScope::cases())
            ->contains(fn (ProviderScope $scope): bool => $user->can($scope->module().'-update')));

        // Reporte de terceros PEP (2026-12-14): habilidad sin modelo para el menú, el buscador F2 y la guía.
        Gate::define('view-provider-pep-report', fn (User $user): bool => $user->can('viewPepReport', ProviderLinkage::class));

        // Pantallas de indicadores por proceso (menú Home, 2026-12-14): se abren con cualquier permiso de lectura del
        // proceso; dentro, cada bloque se muestra solo con su propio permiso.
        Gate::define('view-administrative-indicators', fn (User $user): bool => $user->canAny(['administrative-providers-read', 'supply-periods-read', 'purchase-orders-read', 'kardex-read']));
        Gate::define('view-purchasing-indicators', fn (User $user): bool => $user->can('commercial-providers-read'));
        // Reglas de negocio (2026-12-16): solo el rol Administrador, por rol y no por permiso, para que no se delegue
        // desde la matriz de Roles.
        Gate::define('view-business-rules', fn (User $user): bool => $user->hasRole(Role::ADMINISTRATOR));
        Gate::define('view-pharmacy-indicators', fn (User $user): bool => $user->canAny(['pendings-read', 'inventory-balances-read', 'new-products-read', 'stock-outs-read']));
        // Talento Humano (2026-12-21): lectura de empleados, contratos o evaluaciones; dentro, cada bloque con su permiso.
        Gate::define('view-hr-indicators', fn (User $user): bool => $user->canAny(['employees-read', 'employee-contracts-read', 'employee-evaluations-read']));

        // 191 caracteres: con utf8mb4 (4 bytes por carácter) 191 × 4 = 764 bytes, bajo el límite
        // de 767 bytes de índice de MySQL antiguos; evita errores en columnas string con unique().
        Schema::defaultStringLength(191);

        // Los paginadores usan el marcado de Bootstrap 5 (plantilla qompac-ui).
        Paginator::useBootstrapFive();

        // Fuera de producción, acceder a una relación no cargada lanza excepción (detecta N+1):
        // cargar siempre con with()/load()/loadMissing(). En producción solo se carga sin error.
        Model::preventLazyLoading(! app()->isProduction());

        /**
         * Columnas estándar de auditoría (timestamps, eliminación lógica y userstamps)
         * con comentario en cada columna, como exige la convención del proyecto.
         * Uso en migraciones: $table->auditColumns(). Las columnas *_by son índices sin llave
         * foránea (un usuario eliminado no rompe la auditoría); las llena el trait Userstamps.
         */
        Blueprint::macro('auditColumns', function (): void {
            /** @var Blueprint $this */
            $this->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $this->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
            $this->softDeletes()->comment('Fecha de eliminación lógica.');
            $this->unsignedBigInteger('created_by')->nullable()->index()->comment('Usuario que creó el registro.');
            $this->unsignedBigInteger('updated_by')->nullable()->index()->comment('Usuario que modificó el registro por última vez.');
            $this->unsignedBigInteger('deleted_by')->nullable()->index()->comment('Usuario que eliminó el registro.');
        });
    }

    /**
     * Comportamientos por defecto de la aplicación.
     */
    protected function configureDefaults(): void
    {
        // Toda fecha de Laravel (now(), casts, Date::) es CarbonImmutable: addDays() devuelve una
        // copia y no altera la fecha original.
        Date::use(CarbonImmutable::class);

        // En producción bloquea comandos destructivos (migrate:fresh, db:wipe, etc.).
        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Política única de contraseñas (8 caracteres, mayúscula, minúscula, número y carácter especial).
        Password::defaults(fn (): Password => PasswordPolicy::rule());
    }
}

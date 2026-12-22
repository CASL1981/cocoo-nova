<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\Holiday;
use App\Models\Process;
use App\Models\Role;
use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionReviewRules;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Resumen de solo lectura de las reglas de negocio configurables (pantalla business-rules.index, solo Administrador;
 * decisión del 2026-12-16). No guarda nada: lee Datos de la empresa, Parámetros del proceso administrativo,
 * directores y reemplazos, cargos y la matriz de permisos, y cada bloque enlaza a la pantalla donde se cambia.
 *
 * Cada bloque: ['key', 'title', 'icon', 'route' (donde se cambia), 'link_label', 'rules' => lista de
 * ['label', 'lines' (lista de textos; vacía = "Sin configurar"), 'hint'?]].
 * alerts(): faltantes que bloquean o desvían un proceso (ej. un proceso sin director no puede aprobar proveedores).
 */
final class BusinessRulesSummary
{
    public function __construct(
        private readonly CompanySettings $company,
        private readonly AdministrativeSettings $administrative,
        private readonly RequisitionReviewRules $reviewRules,
    ) {}

    /**
     * Bloques de la pantalla en orden.
     *
     * @return list<array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>}>
     */
    public function sections(): array
    {
        return [$this->providers(), $this->customers(), $this->requisitions(), $this->purchaseOrders(), $this->businessDays(), $this->humanResources(), $this->access()];
    }

    /**
     * Configuración faltante o inconsistente, con la pantalla donde se corrige.
     *
     * @return list<array{message: string, route: string}>
     */
    public function alerts(): array
    {
        $alerts = [];
        $year = now()->year;

        foreach ([Process::GENERAL_MANAGEMENT, ProviderScope::Administrative->processName(), ProviderScope::Commercial->processName()] as $name) {
            $process = Process::named($name);

            if ($process === null) {
                $alerts[] = ['message' => "No existe o está inactivo el proceso {$name}: nadie puede aprobar por él.", 'route' => 'processes.index'];
            } elseif ($process->approverNames() === []) {
                $alerts[] = ['message' => "El proceso {$name} no tiene director activo ni reemplazo vigente: sus aprobaciones quedan bloqueadas.", 'route' => 'processes.index'];
            }
        }

        if ($this->company->complianceOfficerIds() === []) {
            $alerts[] = ['message' => 'No hay oficial de cumplimiento: los proveedores y clientes PEP no pueden recibir su visto bueno.', 'route' => 'company-settings.index'];
        }

        foreach ([$year, $year + 1] as $wageYear) {
            if ($this->company->minimumWage($wageYear) === null && ($wageYear === $year || now()->month === 12)) {
                $alerts[] = ['message' => "Falta el SMMLV de {$wageYear}: no se puede calcular el tope del FO-300-01 en órdenes de ese año.", 'route' => 'company-settings.index'];
            }
        }

        if (Holiday::query()->ofYear($year)->doesntExist()) {
            $alerts[] = ['message' => "No hay festivos cargados para {$year}: los plazos en días hábiles solo excluyen domingos.", 'route' => 'holidays.index'];
        }

        $positionIds = [
            ...$this->company->verifierPositions(ProviderScope::Administrative),
            ...$this->company->verifierPositions(ProviderScope::Commercial),
            ...$this->administrative->managerPositionIds(),
            ...$this->company->customerVerifierPositions(),
            ...$this->company->customerSellerPositions(),
        ];

        foreach (HrCharacteristicOption::withTrashed()->whereKey($positionIds)->get() as $position) {
            if ($position->trashed() || $position->status !== Status::Active) {
                $alerts[] = ['message' => "El cargo {$position->name} está configurado como verificador o gestor, pero está inactivo o eliminado.", 'route' => 'company-settings.index'];
            }
        }

        foreach (ProviderScope::cases() as $scope) {
            if ($this->verifierNames($scope) === []) {
                $alerts[] = ['message' => "Nadie puede verificar proveedores {$scope->pluralLabel()}: revisa el permiso Procesar y los cargos verificadores.", 'route' => 'company-settings.index'];
            }
        }

        if ($this->customerVerifierNames() === []) {
            $alerts[] = ['message' => 'Nadie puede verificar el formato de clientes: revisa el permiso Procesar de Clientes y los cargos verificadores.', 'route' => 'company-settings.index'];
        }

        if ($this->reviewRules->managers()->isEmpty()) {
            $alerts[] = ['message' => 'Ningún usuario activo recibe los avisos de Administrativa sobre requisiciones (permiso y cargo gestor).', 'route' => 'supply-periods.index'];
        }

        $levelGaps = EvaluationLevel::coverageGaps();

        if ($levelGaps !== []) {
            $alerts[] = ['message' => 'Resultados de evaluación sin nivel activo ('.implode(', ', $levelGaps).'): esas evaluaciones no se pueden guardar.',
                'route' => 'evaluation-levels.index'];
        }

        if (blank($this->company->legal_representative_name) || blank($this->company->legal_representative_identification)) {
            $alerts[] = ['message' => 'Falta el representante legal en Datos de la empresa: los contratos de trabajo salen con esos datos en blanco.',
                'route' => 'company-settings.index'];
        }

        return $alerts;
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function providers(): array
    {
        $rules = [];

        foreach (ProviderScope::cases() as $scope) {
            $module = $scope->module();
            $label = 'proveedores '.$scope->pluralLabel();
            $positions = $this->company->verifierPositions($scope);

            $rules[] = ['label' => "Registran y envían a revisión ({$label})", 'lines' => $this->holders("{$module}-update"),
                'hint' => 'Permiso Editar del módulo; abrir la actualización anual exige además Crear.'];
            $rules[] = ['label' => "Verifican ({$label})", 'lines' => $this->verifierNames($scope),
                'hint' => $positions === []
                    ? 'Permiso Procesar, sin restricción de cargo.'
                    : 'Permiso Procesar y uno de los cargos: '.implode(', ', $this->positionNames($positions)).'.'];
            $rules[] = ['label' => "Aprueban ({$label})", 'lines' => Process::named($scope->processName())?->approverNames() ?? [],
                'hint' => "Director del proceso {$scope->processName()} y sus reemplazos vigentes con todas las funciones."];
        }

        $officers = User::query()->whereKey($this->company->complianceOfficerIds())->get()
            ->map(fn (User $user): string => $user->fullName())->pipe(self::strings(...));

        $rules[] = ['label' => 'Oficial de cumplimiento (principal y suplente)', 'lines' => $officers,
            'hint' => 'Da el visto bueno a los PEP y puede dejar observaciones a los demás.'];
        $rules[] = ['label' => 'Aprobación de Gerencia para PEP', 'lines' => [$this->company->managementApprovalMode()->label()]];
        $rules[] = ['label' => 'Enlace del proveedor (diligencia y firma sin usuario)', 'lines' => [
            $this->company->provider_invitation_without_approved_form
                ? 'También a proveedores sin FO-300-01 aprobado (primer formato)'
                : 'Solo para actualizar un FO-300-01 aprobado',
        ], 'hint' => 'Lo envía quien tenga los permisos Crear y Editar del proceso; una solicitud por año.'];

        $wage = $this->company->minimumWage(now()->year);
        $multiplier = $this->company->provider_form_wage_multiplier;
        $rules[] = ['label' => 'Tope para exigir el FO-300-01 (administrativos)', 'lines' => $wage === null ? [] : [
            "{$multiplier} SMMLV = $ ".number_format($wage * $multiplier, 0, ',', '.').' (SMMLV '.now()->year.': $ '.number_format($wage, 0, ',', '.').')',
        ], 'hint' => 'Por orden o acumulado mensual por proceso, con IVA. Comercial siempre exige el formato.'];

        return ['key' => 'providers', 'title' => 'Proveedores (FO-300-01)', 'icon' => 'bi-briefcase', 'route' => 'company-settings.index',
            'link_label' => 'Datos de la empresa', 'rules' => $rules];
    }

    /**
     * Clientes (FO-300-14 / FO-300-36, 2026-12-22): quién registra, verifica y aprueba (Dirección Comercial; Gerencia
     * los PEP y, por el Consejo de Administración con acta, los asociados) y el modo de la firma de Gerencia.
     *
     * @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>}
     */
    private function customers(): array
    {
        $positions = $this->company->customerVerifierPositions();
        $commercial = ProviderScope::Commercial->processName();

        return ['key' => 'customers', 'title' => 'Clientes (FO-300-14 / FO-300-36)', 'icon' => 'bi-person-lines-fill', 'route' => 'company-settings.index',
            'link_label' => 'Datos de la empresa', 'rules' => [
                ['label' => 'Registran y envían a verificación', 'lines' => $this->holders('customers-update'),
                    'hint' => 'Permiso Editar de Clientes; abrir la actualización anual exige además Crear.'],
                ['label' => 'Verifican', 'lines' => $this->customerVerifierNames(),
                    'hint' => $positions === [] ? 'Permiso Procesar de Clientes, sin restricción de cargo.'
                        : 'Permiso Procesar de Clientes y uno de los cargos: '.implode(', ', $this->positionNames($positions)).'.'],
                ['label' => 'Aprueban clientes no asociados ni PEP', 'lines' => Process::named($commercial)?->approverNames() ?? [],
                    'hint' => "Director del proceso {$commercial} y sus reemplazos vigentes con todas las funciones."],
                ['label' => 'Aprueban clientes PEP y asociados', 'lines' => Process::named(Process::GENERAL_MANAGEMENT)?->approverNames() ?? [],
                    'hint' => 'Gerencia, previa verificación del oficial de cumplimiento; en los asociados firma por el Consejo de Administración con el número y la fecha del acta.'],
                ['label' => 'Firma de Gerencia (PEP y asociados)', 'lines' => [$this->company->customerManagementApprovalMode()->label()],
                    'hint' => 'En físico, quien procesa clientes registra la firma en papel y con eso el formato queda aprobado.'],
                ['label' => 'Vendedores (se eligen en el espacio reservado)', 'lines' => [$this->company->customerSellerPositions() === []
                    ? 'Cualquier usuario activo'
                    : HrCharacteristicOption::withTrashed()->whereKey($this->company->customerSellerPositions())->orderBy('name')->pluck('name')->join(', ')],
                    'hint' => 'Usuarios activos con esos cargos. El vendedor recibe el aviso cuando el cliente firma por el enlace; sin vendedor, los administradores.'],
                ['label' => 'Espacio reservado de la empresa', 'lines' => ['Se corrige en cualquier estado del formato con "Editar espacio reservado"'],
                    'hint' => 'Permiso Editar de Clientes. Cambiar si es asociado no se permite con el formato en revisión (cambia quién lo aprueba).'],
                ['label' => 'Enlace del cliente (diligencia y firma sin usuario)', 'lines' => [
                    $this->company->customer_invitation_without_approved_form
                        ? 'También a clientes sin formato aprobado (primer formato)'
                        : 'Solo para actualizar un formato aprobado',
                ], 'hint' => 'Lo envía quien tenga los permisos Crear y Editar de Clientes, uno por uno o a varios desde el listado; un formato por año.'],
            ]];
    }

    /**
     * Usuarios activos que hoy pueden verificar clientes (permiso Procesar de Clientes y cargo verificador).
     *
     * @return list<string>
     */
    private function customerVerifierNames(): array
    {
        $positions = $this->company->customerVerifierPositions();

        return User::query()->permission('customers-process')->where('status', UserStatus::Active)
            ->when($positions !== [], fn ($query) => $query->whereHas('employee', fn ($employee) => $employee->whereIn('position_id', $positions)))
            ->orderBy('name')->get()
            ->map(fn (User $user): string => $user->fullName())->pipe(self::strings(...));
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function requisitions(): array
    {
        $settings = $this->administrative;
        $managerPositions = $settings->managerPositionIds();

        $reviewers = Process::query()->active()->with('director')->orderBy('name')->get()
            ->map(fn (Process $process): string => $process->name.': '.(implode(', ', $process->approverNames(forRequisitions: true)) ?: 'sin revisor'))
            ->pipe(self::strings(...));

        $requesters = User::query()->where('can_request_supplies', true)->where('status', UserStatus::Active)->count();

        return ['key' => 'requisitions', 'title' => 'Requisiciones', 'icon' => 'bi-basket', 'route' => 'supply-periods.index',
            'link_label' => 'Períodos y parámetros', 'rules' => [
                ['label' => 'Frecuencia de los períodos', 'lines' => [AdministrativeSettings::PERIOD_OPTIONS[$settings->period_months] ?? "{$settings->period_months} meses"]],
                ['label' => 'Pedidos', 'lines' => ["Desde el día 1 hasta el día {$settings->cutoff_day} del mes anterior al período (al siguiente hábil)."]],
                ['label' => 'Plazo de revisión del director', 'lines' => ["{$settings->review_business_days} días hábiles"]],
                ['label' => 'Revisan por proceso (director y reemplazos vigentes)', 'lines' => $reviewers,
                    'hint' => 'El director titular lo revisa Gerencia. Cuenta el reemplazo "Solo requisiciones".'],
                ['label' => 'Usuarios que pueden solicitar', 'lines' => ["{$requesters} usuario(s) activo(s) con \"Solicita suministros\""]],
                ['label' => 'Administrativa (reciben los avisos)', 'lines' => $this->reviewRules->managers()->map(fn (User $user): string => $user->fullName())->pipe(self::strings(...)),
                    'hint' => $managerPositions === [] ? 'Todos los que tienen Procesar en Períodos y requisiciones.'
                        : 'Procesar en Períodos y requisiciones y uno de los cargos: '.implode(', ', $this->positionNames($managerPositions)).'.'],
                ['label' => 'Alerta por consumo', 'lines' => ["Sobre el promedio de los últimos {$settings->consumption_periods} períodos + {$settings->consumption_tolerance_percent} %"]],
                ['label' => 'Entregas', 'lines' => [AdministrativeSettings::DELIVERY_MODES[$settings->delivery_mode] ?? $settings->delivery_mode,
                    "Alerta de recibido sin confirmar: {$settings->receipt_alert_business_days} días hábiles"]],
            ]];
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function purchaseOrders(): array
    {
        $settings = $this->administrative;
        $process = ProviderScope::Administrative->processName();

        return ['key' => 'purchase-orders', 'title' => 'Órdenes de compra', 'icon' => 'bi-receipt', 'route' => 'supply-periods.index',
            'link_label' => 'Parámetros del proceso', 'rules' => [
                ['label' => 'Aprueban', 'lines' => Process::named($process)?->approverNames() ?? [],
                    'hint' => "Director del proceso {$process} y sus reemplazos vigentes con todas las funciones."],
                ['label' => 'Revisan, envían y reciben', 'lines' => $this->holders('purchase-orders-process')],
                ['label' => 'Numeración', 'lines' => ["Siguiente: {$settings->purchase_order_prefix}{$settings->purchase_order_next_number} · "
                    .(AdministrativeSettings::PURCHASE_ORDER_NUMBER_ON[$settings->purchase_order_number_on] ?? $settings->purchase_order_number_on)]],
                ['label' => 'Firma electrónica de órdenes', 'lines' => [$settings->purchase_order_electronic_signature ? 'Encendida' : 'Apagada']],
                ['label' => 'Entrega por defecto', 'lines' => array_values(array_filter([$this->company->purchaseDeliveryPlace(), $this->company->purchase_delivery_time]))],
            ]];
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function businessDays(): array
    {
        $year = now()->year;

        return ['key' => 'business-days', 'title' => 'Días hábiles', 'icon' => 'bi-calendar-event', 'route' => 'holidays.index',
            'link_label' => 'Festivos', 'rules' => [
                ['label' => 'Sábado', 'lines' => [$this->company->saturday_is_business_day ? 'Es día hábil' : 'No es día hábil']],
                ['label' => "Festivos {$year}", 'lines' => ['Cargados: '.Holiday::query()->ofYear($year)->count()], 'hint' => 'La ley colombiana fija 18 al año.'],
                ['label' => 'Festivos '.($year + 1), 'lines' => ['Cargados: '.Holiday::query()->ofYear($year + 1)->count()]],
            ]];
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function humanResources(): array
    {
        $levels = EvaluationLevel::query()->where('status', Status::Active)->orderBy('min_result')->get()
            ->map(fn (EvaluationLevel $level): string => "{$level->name}: {$level->rangeLabel()}")->pipe(self::strings(...));

        return ['key' => 'human-resources', 'title' => 'Talento Humano', 'icon' => 'bi-people', 'route' => 'evaluation-levels.index',
            'link_label' => 'Niveles de evaluación', 'rules' => [
                ['label' => 'Niveles de evaluación activos', 'lines' => $levels,
                    'hint' => 'Interpretan el resultado (1.00 a 5.00, dos decimales). Cada evaluación conserva la interpretación con la que se guardó.'],
                ['label' => 'Configuran los niveles', 'lines' => $this->holders('evaluation-levels-update')],
                ['label' => 'Registran evaluaciones', 'lines' => $this->holders('employee-evaluations-create'),
                    'hint' => 'Solo en empleados activos; la hoja de vida exige además leer Empleados.'],
                ['label' => 'Ven los datos sensibles de empleados', 'lines' => $this->holders('employees-process'),
                    'hint' => 'Salario (también el del contrato y su PDF), enfermedad del familiar, PEP, recursos públicos y población especial.'],
                ['label' => 'Contratos de trabajo', 'lines' => [
                    'Un solo contrato activo por empleado, y solo para empleados activos.',
                    'Un empleado con contrato activo no se inactiva: primero se termina el contrato con fecha y motivo del retiro.',
                    'Los contratos no se eliminan; un terminado se consulta y se puede reabrir si el empleado sigue activo sin otro contrato.',
                    'Término fijo: terminación antes de cumplir un año y período de prueba obligatorio.',
                    'Representante legal del PDF: '.($this->company->legal_representative_name ?: 'sin definir').' ('.($this->company->legal_representative_title ?: 'sin cargo').').',
                ], 'hint' => 'El representante legal se cambia en Datos de la empresa.'],
                ['label' => 'Seguridad social y novedades', 'lines' => [
                    'Solo en contratos activos; las vigencias de un contrato no se cruzan.',
                    'Una novedad nueva no cierra la anterior: el sistema pide ponerle su fecha de fin primero.',
                    'La novedad de ingreso toma la primera novedad del contrato y la firma el Coordinador de Talento Humano.',
                ], 'hint' => 'EPS, pensiones, cesantías y ARL se administran en Talento Humano → Características.'],
                ['label' => 'Crean y editan contratos', 'lines' => $this->holders('employee-contracts-create'),
                    'hint' => 'Crear exige además ver datos sensibles (el salario es obligatorio).'],
            ]];
    }

    /** @return array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>} */
    private function access(): array
    {
        $roles = Role::query()->withCount(['assignedUsers' => fn ($query) => $query->where('status', UserStatus::Active)])->orderBy('name')->get()
            ->map(fn (Role $role): string => "{$role->name}: {$role->assigned_users_count} usuario(s) activo(s)")->pipe(self::strings(...));

        $sensitive = [
            'Roles y permisos' => 'roles-update',
            'Usuarios (crear y editar)' => 'users-update',
            'Datos de la empresa' => 'company-settings-update',
            'Anular movimientos de kardex' => 'kardex-reverse',
            'Devolver o anular órdenes de compra' => 'purchase-orders-reverse',
        ];

        $rules = [['label' => 'Roles', 'lines' => $roles]];

        foreach ($sensitive as $label => $permission) {
            $rules[] = ['label' => $label, 'lines' => $this->holders($permission)];
        }

        return ['key' => 'access', 'title' => 'Accesos', 'icon' => 'bi-shield-lock', 'route' => 'roles.index',
            'link_label' => 'Roles', 'rules' => $rules];
    }

    /**
     * Roles con el permiso y cuántos usuarios activos lo tienen. Ej.: ['Administrador, Secretaria', '4 usuario(s) activo(s)'].
     *
     * @return list<string>
     */
    private function holders(string $permission): array
    {
        $roles = Role::query()->whereHas('permissions', fn ($query) => $query->where('name', $permission))->orderBy('name')->pluck('name')->all();

        if ($roles === []) {
            return [];
        }

        $users = User::query()->permission($permission)->where('status', UserStatus::Active)->count();

        return [implode(', ', $roles), "{$users} usuario(s) activo(s)"];
    }

    /**
     * Usuarios activos que hoy pueden verificar proveedores del tipo (permiso Procesar y cargo verificador).
     *
     * @return list<string>
     */
    private function verifierNames(ProviderScope $scope): array
    {
        $positions = $this->company->verifierPositions($scope);

        return User::query()->permission(PermissionCatalog::permissionName($scope->module(), 'process'))
            ->where('status', UserStatus::Active)
            ->when($positions !== [], fn ($query) => $query->whereHas('employee', fn ($employee) => $employee->whereIn('position_id', $positions)))
            ->orderBy('name')->get()
            ->map(fn (User $user): string => $user->fullName())->pipe(self::strings(...));
    }

    /**
     * Colección de textos como lista (las etiquetas de la pantalla). Ej.: collect(['Ana', 'Luis']) → ['Ana', 'Luis'].
     *
     * @param  Collection<array-key, mixed>  $items
     * @return list<string>
     */
    private static function strings(Collection $items): array
    {
        return array_values($items->map(fn (mixed $item): string => is_scalar($item) ? (string) $item : '')->all());
    }

    /**
     * Nombres de los cargos configurados (incluidos inactivos o eliminados, para no ocultar el problema).
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function positionNames(array $ids): array
    {
        return HrCharacteristicOption::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name')->pipe(self::strings(...));
    }
}

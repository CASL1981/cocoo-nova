<?php

declare(strict_types=1);

namespace App\Settings;

use App\Enums\ManagementApprovalMode;
use App\Enums\ProviderScope;
use Spatie\LaravelSettings\Settings;

/**
 * Datos de la empresa usados por formatos, PDF y correos (ej. orden de compra FO-400-28).
 *
 * Se editan en Configuración → Empresa; nunca se escriben fijos en plantillas.
 * Se obtienen por inyección o con app(CompanySettings::class).
 *
 * Paquete spatie/laravel-settings: grupo 'company' en la tabla settings. Los valores iniciales los fijan
 * las migraciones de database/settings (se indican en cada propiedad como "Defecto"); después mandan los
 * datos guardados en pantalla. Lo transversal de proveedores, firmas y días hábiles también vive aquí.
 */
final class CompanySettings extends Settings
{
    // Razón social. Defecto: 'COODESCOR'.
    public string $legal_name;

    // NIT tal como debe aparecer en los documentos (puede incluir el dígito de verificación). Defecto: '812001561'.
    public string $nit;

    // Dirección, ciudad, teléfono, correo y sitio web de contacto: null por defecto (los fija
    // CompanySettingsSeeder o la pantalla). Dirección y ciudad son el sitio de entrega de respaldo de las OC.
    public ?string $address;

    public ?string $city;

    public ?string $phone;

    public ?string $email;

    public ?string $website;

    // Ruta del logo en el disco public; null si no se ha cargado (defecto). Se embebe en los PDF.
    public ?string $logo_path;

    // Representante legal (2026-12-18): firma como EMPLEADOR los contratos de trabajo (Talento Humano). Nombre, cédula
    // (texto, como se imprime: ej. 12.345.678), lugar de expedición y cargo con que firma. Defecto: null, y el cargo
    // 'Gerente'. Sin nombre, el contrato sale con la línea en blanco y Reglas de negocio lo avisa.
    public ?string $legal_representative_name;

    public ?string $legal_representative_identification;

    public ?string $legal_representative_expedition_place;

    public ?string $legal_representative_title;

    // Usuario oficial de cumplimiento: da el visto bueno a los proveedores PEP y puede dejar observación a los
    // demás. Defecto: null (sin oficial; CompanySettingsSeeder lo fija por identificación).
    public ?int $compliance_officer_id;

    // Oficial de cumplimiento suplente: mismas facultades del principal (actúa en su ausencia). Defecto: null.
    public ?int $compliance_alternate_officer_id;

    /**
     * Salario mínimo mensual legal vigente por año (ej. ['2026' => 1750905]).
     * Defecto: solo 2026 = $1.750.905. Cada enero hay que agregar el del año nuevo en Datos de la empresa:
     * sin él, ProviderPurchaseRules::threshold() rechaza las compras de ese año.
     *
     * @var array<int|string, int>
     */
    public array $minimum_wages;

    // Múltiplo del SMMLV desde el cual una orden (o el acumulado mensual) exige el FO-300-01. Defecto: 2.
    // Tope = SMMLV del año × múltiplo; ej. 2026: 1.750.905 × 2 = $3.501.810. Una orden de $3.501.810 aún no
    // lo exige; una de $3.501.811 sí (se exige al SUPERAR el tope, ver ProviderPurchaseRules).
    public int $provider_form_wage_multiplier;

    // Cómo aprueba la Gerencia a los proveedores PEP: physical (registro informativo) o system (ManagementApprovalMode).
    // Defecto: 'physical' (la firma de Gerencia se hace en papel y solo se registra; no bloquea la aprobación).
    public string $provider_pep_management_approval;

    /**
     * Cargos (ids de Talento Humano → Cargos) que verifican cada tipo de proveedor; vacío = cualquier cargo.
     * Llave = ProviderScope ('administrative', 'commercial'). Defecto: ['administrative' => [], 'commercial' => []]
     * (sin restricción; ProviderVerifierSeeder carga los cargos iniciales). El permiso `process` se exige aparte.
     *
     * @phpstan-var array<string, list<int>>
     */
    public array $provider_verifier_positions;

    // El enlace del proveedor (diligenciar y firmar el FO-300-01 sin usuario) también se envía a proveedores sin un
    // formato aprobado: su primer FO-300-01 (vinculación). Defecto: true (2026-12-18). Con false, el enlace solo
    // sirve para actualizar un formato aprobado (vigente, vencido o histórico). Lo usa Provider::canReceiveFormLink().
    public bool $provider_invitation_without_approved_form;

    // Cómo aprueba la Gerencia a los clientes PEP y, en nombre del Consejo de Administración, a los asociados:
    // physical (se registra la firma en papel y con eso queda aprobado) o system (aprueba con su contraseña).
    // Defecto: 'physical'. Lo lee customerManagementApprovalMode().
    public string $customer_pep_management_approval;

    /**
     * Cargos (ids de Talento Humano → Cargos) que verifican el formato de clientes; vacío = cualquier cargo con el
     * permiso customers-process. Defecto: [] (CustomerVerifierSeeder carga Auxiliar y Coordinador de Compras).
     *
     * @var list<int>
     */
    public array $customer_verifier_positions;

    /**
     * Cargos (ids de Talento Humano → Cargos) de los vendedores: solo los usuarios activos con esos cargos se eligen
     * como vendedor de un cliente; vacío = cualquier usuario activo. Defecto: [] (CustomerSellerSeeder).
     *
     * @var list<int>
     */
    public array $customer_seller_positions;

    // Enlace del cliente (2026-12-22): true (defecto) = también a clientes sin formato aprobado (primer formato).
    public bool $customer_invitation_without_approved_form;

    // Sitio de entrega por defecto de las órdenes de compra; null (defecto) = dirección y ciudad de la empresa.
    public ?string $purchase_delivery_place;

    // Tiempo de entrega por defecto de las órdenes de compra. Defecto: '5 días hábiles' (texto libre, no se calcula).
    public ?string $purchase_delivery_time;

    // Calendario laboral: el sábado cuenta como día hábil (hoy no). Se edita en Configuración → Festivos
    // (UpdateWorkingDays) y lo usa App\Support\BusinessDays. Defecto: false (la empresa no labora sábados en
    // lo administrativo): de viernes, 1 día hábil después es el lunes siguiente (si no es festivo).
    public bool $saturday_is_business_day;

    /** Grupo de spatie/laravel-settings: las llaves se guardan como 'company.{propiedad}'. */
    public static function group(): string
    {
        return 'company';
    }

    /**
     * Sitio de entrega que traen las órdenes de compra: el configurado o la dirección de la empresa.
     * Ej.: sin sitio configurado, dirección "Calle 1 # 2-3" y ciudad "Montería" → "Calle 1 # 2-3, Montería";
     * sin ninguno de los dos → '' (cadena vacía).
     */
    public function purchaseDeliveryPlace(): string
    {
        return $this->purchase_delivery_place
            ?? trim(implode(', ', array_filter([$this->address, $this->city])));
    }

    /**
     * Usuarios que actúan como oficial de cumplimiento: el principal y el suplente configurados.
     * Omite los vacíos: ej. principal 7 y sin suplente → [7]; ninguno → [] (nadie da el visto bueno PEP).
     *
     * @return list<int>
     */
    public function complianceOfficerIds(): array
    {
        return array_values(array_filter([$this->compliance_officer_id, $this->compliance_alternate_officer_id]));
    }

    /**
     * SMMLV del año indicado, o null si aún no está configurado. La llave guardada '2026' (texto) y el
     * entero 2026 son la misma llave en un arreglo PHP, por eso se busca con el entero.
     */
    public function minimumWage(int $year): ?int
    {
        return $this->minimum_wages[$year] ?? null;
    }

    /** Modo de aprobación de Gerencia como enum; un valor guardado desconocido se trata como Physical. */
    public function managementApprovalMode(): ManagementApprovalMode
    {
        return ManagementApprovalMode::tryFrom($this->provider_pep_management_approval) ?? ManagementApprovalMode::Physical;
    }

    /**
     * Cargos que verifican el tipo de proveedor indicado; vacío = sin restricción por cargo.
     * Convierte a entero los ids (pueden llegar como texto desde el formulario).
     *
     * @return list<int>
     */
    public function verifierPositions(ProviderScope $scope): array
    {
        return array_map('intval', $this->provider_verifier_positions[$scope->value] ?? []);
    }

    /** Modo de aprobación de Gerencia para clientes; un valor guardado desconocido se trata como Physical. */
    public function customerManagementApprovalMode(): ManagementApprovalMode
    {
        return ManagementApprovalMode::tryFrom($this->customer_pep_management_approval) ?? ManagementApprovalMode::Physical;
    }

    /**
     * Cargos que verifican el formato de clientes; vacío = sin restricción por cargo.
     *
     * @return list<int>
     */
    public function customerVerifierPositions(): array
    {
        return array_map('intval', $this->customer_verifier_positions);
    }

    /**
     * Cargos de los vendedores de clientes; vacío = cualquier usuario activo.
     *
     * @return list<int>
     */
    public function customerSellerPositions(): array
    {
        return array_map('intval', $this->customer_seller_positions);
    }

    /** URL pública del logo (/storage/{ruta}, requiere storage:link), o null si no hay logo cargado. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }
}

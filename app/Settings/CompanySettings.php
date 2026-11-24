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
 */
final class CompanySettings extends Settings
{
    public string $legal_name;

    // NIT tal como debe aparecer en los documentos (puede incluir el dígito de verificación).
    public string $nit;

    public ?string $address;

    public ?string $city;

    public ?string $phone;

    public ?string $email;

    public ?string $website;

    // Ruta del logo en el disco public; null si no se ha cargado.
    public ?string $logo_path;

    // Usuario oficial de cumplimiento: verifica a los proveedores PEP y puede observar a los demás.
    public ?int $compliance_officer_id;

    // Oficial de cumplimiento suplente: mismas facultades del principal (actúa en su ausencia).
    public ?int $compliance_alternate_officer_id;

    /**
     * Salario mínimo mensual legal vigente por año (ej. ['2026' => 1750905]).
     *
     * @var array<int|string, int>
     */
    public array $minimum_wages;

    // Múltiplo del SMMLV desde el cual una orden (o el acumulado mensual) exige el FO-300-01.
    public int $provider_form_wage_multiplier;

    // Cómo aprueba la Gerencia a los proveedores PEP: physical (registro informativo) o system (ManagementApprovalMode).
    public string $provider_pep_management_approval;

    /**
     * Cargos (ids de Talento Humano → Cargos) que verifican cada tipo de proveedor; vacío = cualquier cargo.
     *
     * @phpstan-var array<string, list<int>>
     */
    public array $provider_verifier_positions;

    // Sitio de entrega por defecto de las órdenes de compra; null = dirección y ciudad de la empresa.
    public ?string $purchase_delivery_place;

    // Tiempo de entrega por defecto de las órdenes de compra (ej. "5 días hábiles").
    public ?string $purchase_delivery_time;

    // Calendario laboral: el sábado cuenta como día hábil (hoy no). Se edita en Configuración → Festivos
    // (UpdateWorkingDays) y lo usa App\Support\BusinessDays.
    public bool $saturday_is_business_day;

    public static function group(): string
    {
        return 'company';
    }

    /** Sitio de entrega que traen las órdenes de compra: el configurado o la dirección de la empresa. */
    public function purchaseDeliveryPlace(): string
    {
        return $this->purchase_delivery_place
            ?? trim(implode(', ', array_filter([$this->address, $this->city])));
    }

    /**
     * Usuarios que actúan como oficial de cumplimiento: el principal y el suplente configurados.
     *
     * @return list<int>
     */
    public function complianceOfficerIds(): array
    {
        return array_values(array_filter([$this->compliance_officer_id, $this->compliance_alternate_officer_id]));
    }

    /** SMMLV del año indicado, o null si aún no está configurado. */
    public function minimumWage(int $year): ?int
    {
        return $this->minimum_wages[$year] ?? null;
    }

    public function managementApprovalMode(): ManagementApprovalMode
    {
        return ManagementApprovalMode::tryFrom($this->provider_pep_management_approval) ?? ManagementApprovalMode::Physical;
    }

    /**
     * Cargos que verifican el tipo de proveedor indicado; vacío = sin restricción por cargo.
     *
     * @return list<int>
     */
    public function verifierPositions(ProviderScope $scope): array
    {
        return array_map('intval', $this->provider_verifier_positions[$scope->value] ?? []);
    }

    /** URL pública del logo, o null si no hay logo cargado. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }
}

<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Revisión del FO-300-01:
 * - provider_pep_management_approval: la Gerencia aprueba a los proveedores PEP en físico
 *   (registro informativo, por defecto) o en el sistema.
 * - provider_verifier_positions: cargos (ids de Talento Humano → Cargos) que verifican cada tipo
 *   de proveedor; vacío = sin restricción por cargo. Los valores iniciales los pone ProviderVerifierSeeder.
 */
return new class extends SettingsMigration
{
    /**
     * Crea las claves en el grupo "company" (CompanySettings).
     *
     * - provider_pep_management_approval: valor inicial 'physical' (ManagementApprovalMode::Physical): quien
     *   tiene el permiso process registra la firma física de Gerencia y no bloquea la aprobación. Con 'system'
     *   el director de Gerencia debe usar "Aprobar como Gerencia" y sin esa firma la versión no queda aprobada.
     *   Un valor desconocido se trata como 'physical' (CompanySettings::managementApprovalMode()).
     * - provider_verifier_positions: arreglo por alcance (administrative, commercial) con listas de ids de
     *   cargos; valor inicial ambas listas vacías = verifica cualquiera con el permiso process de ese alcance.
     */
    public function up(): void
    {
        $this->migrator->add('company.provider_pep_management_approval', 'physical');
        $this->migrator->add('company.provider_verifier_positions', ['administrative' => [], 'commercial' => []]);
    }
};

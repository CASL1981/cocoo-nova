<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Oficial de cumplimiento principal y suplente: revisan a los proveedores PEP antes de que el director
 * los apruebe. El suplente tiene las mismas facultades del principal. Los valores iniciales los pone
 * CompanySettingsSeeder (los usuarios aún no existen al migrar).
 */
return new class extends SettingsMigration
{
    /**
     * Agrega compliance_officer_id y compliance_alternate_officer_id (ids de users) en null: aún no hay
     * usuarios al migrar. Con ambos en null CompanySettings::complianceOfficerIds() devuelve una lista
     * vacía y nadie puede dar el visto bueno de cumplimiento a un PEP.
     */
    public function up(): void
    {
        $this->migrator->add('company.compliance_officer_id', null);
        $this->migrator->add('company.compliance_alternate_officer_id', null);
    }
};

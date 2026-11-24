<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Oficial de cumplimiento principal y suplente: revisan a los proveedores PEP antes de que el director
 * los apruebe. El suplente tiene las mismas facultades del principal. Los valores iniciales los pone
 * CompanySettingsSeeder (los usuarios aún no existen al migrar).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('company.compliance_officer_id', null);
        $this->migrator->add('company.compliance_alternate_officer_id', null);
    }
};

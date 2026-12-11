<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Valores iniciales de los datos de la empresa; se completan desde la pantalla de configuración.
 */
return new class extends SettingsMigration
{
    /**
     * Crea las propiedades del grupo company (CompanySettings).
     *
     * - legal_name 'COODESCOR' y nit '812001561' (sin dígito de verificación): la razón social y el NIT de
     *   la organización, que encabezan los PDF; no pueden quedar vacíos porque son string no nulos.
     * - address, city, phone, email y website en null: los llena CompanySettingsSeeder o la pantalla.
     * - logo_path en null: aún no hay logo; se carga en Datos de la empresa y se embebe en los PDF.
     */
    public function up(): void
    {
        $this->migrator->add('company.legal_name', 'COODESCOR');
        $this->migrator->add('company.nit', '812001561');
        $this->migrator->add('company.address', null);
        $this->migrator->add('company.city', null);
        $this->migrator->add('company.phone', null);
        $this->migrator->add('company.email', null);
        $this->migrator->add('company.website', null);
        $this->migrator->add('company.logo_path', null);
    }
};

<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Salario mínimo mensual legal vigente (SMMLV) por año y múltiplo que hace exigible el
 * formato FO-300-01 a un proveedor (orden o acumulado mensual mayor a 2 SMMLV).
 *
 * Se guardan en el grupo "company" de spatie/laravel-settings (CompanySettings) y se editan en Datos de la
 * empresa; los años siguientes se agregan desde la pantalla, no con migraciones nuevas.
 */
return new class extends SettingsMigration
{
    /**
     * Crea las dos claves con sus valores iniciales.
     *
     * - minimum_wages: arreglo año => SMMLV en pesos enteros. Valor inicial solo 2026 = $1.750.905.
     *   Un año sin valor hace que CompanySettings::minimumWage() devuelva null.
     * - provider_form_wage_multiplier: cuántos SMMLV marcan el tope. Valor inicial 2.
     *   Tope = SMMLV del año × múltiplo. Ej.: 1.750.905 × 2 = $3.501.810; una orden (o el acumulado mensual
     *   del proceso, con IVA) por encima de ese valor exige el FO-300-01 (ProviderPurchaseRules).
     */
    public function up(): void
    {
        $this->migrator->add('company.minimum_wages', ['2026' => 1750905]);
        $this->migrator->add('company.provider_form_wage_multiplier', 2);
    }
};

<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Sitio y tiempo de entrega por defecto de las órdenes de compra (FO-400-28). El proveedor entrega en
 * Administrativa (decisión del 2026-11-20); cada orden los trae así y se pueden cambiar en el borrador.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        // Vacío = la dirección y ciudad de la empresa.
        $this->migrator->add('company.purchase_delivery_place', null);
        $this->migrator->add('company.purchase_delivery_time', '5 días hábiles');
    }
};

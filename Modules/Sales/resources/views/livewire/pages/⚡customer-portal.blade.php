<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Modules\Sales\App\Livewire\Customers\CustomerPortal;

/**
 * Página pública del cliente para diligenciar y firmar su formato de vinculación sin usuario (ruta customer-portal.show,
 * sin sesión de la aplicación; fase 3, 2026-12-22). La lógica está en Modules\Sales\App\Livewire\Customers\CustomerPortal.
 */
new #[Layout('layouts.portal', ['subtitle' => 'Vinculación y actualización de clientes'])] #[Title('Formato de vinculación de clientes')] class extends CustomerPortal
{
};
?>

@include('sales::livewire.customers.customer-portal-body')

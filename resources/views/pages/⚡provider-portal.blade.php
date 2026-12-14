<?php

use App\Livewire\Providers\ProviderPortal;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Página pública del proveedor para actualizar y firmar el FO-300-01 sin usuario (ruta provider-portal.show, sin
 * sesión de la aplicación; 2026-12-11). La lógica está en App\Livewire\Providers\ProviderPortal.
 */
new #[Layout('layouts.portal')] #[Title('Actualización del FO-300-01')] class extends ProviderPortal
{
};
?>

@include('livewire.providers.provider-portal-body')

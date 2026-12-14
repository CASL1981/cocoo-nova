<?php

use App\Enums\ProviderScope;
use App\Livewire\Providers\ProviderReport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Reportes → Administrativo → Proveedores administrativos: información completa (2026-12-14). La lógica y la vista son comunes a
 * los dos procesos (App\Livewire\Providers\ProviderReport).
 */
new #[Layout('layouts.app')] #[Title('Proveedores administrativos: información completa')] class extends ProviderReport
{
    protected function scope(): ProviderScope
    {
        return ProviderScope::Administrative;
    }

    protected function reportRoute(): string
    {
        return 'administrative-providers.report';
    }
};
?>

@include('livewire.providers.provider-report-body')
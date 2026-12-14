<?php

use App\Enums\ProviderScope;
use App\Livewire\Providers\ProviderReport;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Reportes → Compras → Proveedores comerciales: información completa (2026-12-14). La lógica y la vista son comunes a
 * los dos procesos (App\Livewire\Providers\ProviderReport).
 */
new #[Layout('layouts.app')] #[Title('Proveedores comerciales: información completa')] class extends ProviderReport
{
    protected function scope(): ProviderScope
    {
        return ProviderScope::Commercial;
    }

    protected function reportRoute(): string
    {
        return 'commercial-providers.report';
    }
};
?>

@include('livewire.providers.provider-report-body')
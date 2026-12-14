<?php

use App\Enums\ProviderScope;
use App\Livewire\Indicators\IndicatorsPage;
use App\Models\ProviderLinkage;
use App\Support\Indicators\ProviderIndicators;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Home → Indicadores Compras (2026-12-14): proveedores comerciales (laboratorios, fabricantes y distribuidores).
 * Permiso: commercial-providers-read (Gate view-purchasing-indicators).
 */
new #[Layout('layouts.app')] #[Title('Indicadores · Compras')] class extends IndicatorsPage
{
    protected function gate(): string
    {
        return 'view-purchasing-indicators';
    }

    public function with(): array
    {
        $period = $this->period();

        return [
            'period' => $period,
            'providers' => new ProviderIndicators(ProviderScope::Commercial, $period),
            'sensitive' => Gate::allows('viewSensitiveReport', [ProviderLinkage::class, ProviderScope::Commercial]),
        ];
    }
};
?>

@php
    $number = fn (int|null $value): string => $value === null ? '—' : number_format($value, 0, ',', '.');
    $compare = $this->comparisonLabel();
@endphp

<div wire:loading.class="opacity-50">
    @include('livewire.indicators.partials.header', [
        'title' => 'Indicadores · Compras', 'icon' => 'bi-cart3',
        'description' => 'Proveedores comerciales de medicamentos y dispositivos médicos: renovación del FO-300-01, segmentos, riesgo y PEP.',
    ])

    @include('livewire.indicators.partials.providers', ['scope' => \App\Enums\ProviderScope::Commercial, 'indicators' => $providers])
</div>

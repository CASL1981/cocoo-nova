<?php

use App\Livewire\Indicators\IndicatorsPage;
use App\Support\Indicators\PharmacyIndicators;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Modules\Pharmacy\App\Models\NewProduct;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Home → Indicadores Farmacia (2026-12-14): pendientes, envíos de Oficina Principal, productos nuevos y agotados.
 * Gate view-pharmacy-indicators (lectura de pendientes, gestión, productos nuevos o agotados); cada dato según su permiso.
 */
new #[Layout('layouts.app')] #[Title('Indicadores · Farmacia')] class extends IndicatorsPage
{
    protected function gate(): string
    {
        return 'view-pharmacy-indicators';
    }

    public function with(): array
    {
        $user = auth()->user();

        return [
            'period' => $this->period(),
            'indicators' => new PharmacyIndicators($this->period(), $user),
            'canPendings' => $user->can('viewAny', Pending::class),
            'canManage' => $user->can('inventory-balances-read'),
            'canNewProducts' => $user->can('viewAny', NewProduct::class),
            'canManageNewProducts' => $user->can('manage', NewProduct::class),
            'canStockOuts' => $user->can('viewAny', StockOut::class),
        ];
    }
};
?>

@php
    $number = fn (int|null $value): string => $value === null ? '—' : number_format($value, 0, ',', '.');
    $compare = $this->comparisonLabel();
    $summary = $indicators->summary();
@endphp

<div wire:loading.class="opacity-50">
    @include('livewire.indicators.partials.header', [
        'title' => 'Indicadores · Farmacia', 'icon' => 'bi-capsule',
        'description' => 'Pendientes de las farmacias y envíos de Oficina Principal. Registrados, cumplidos y días promedio usan el período elegido; lo demás muestra la situación de hoy.',
    ])

    @if ($canPendings || $canManage)
        @php
            $byPoint = $indicators->toSendByServicePoint();
            $byStatus = $indicators->itemsByStatus();
            $byMonth = $indicators->fulfilledByMonth();
            $oldest = $indicators->oldestToSendList();
        @endphp
        <section class="mb-5" id="indicators-pendings" aria-labelledby="indicators-pendings-title">
            <h5 class="dashboard-kpis-title" id="indicators-pendings-title"><i class="bi bi-journal-medical" aria-hidden="true"></i> Pendientes y envíos</h5>
            <div class="row g-3 mb-3">
                @if ($canPendings)
                    <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-pendings-active" label="Pendientes activos" :value="$number($summary['active_pendings'])" icon="bi-journal-medical" tone="info" hint="Hoy, de las sedes que consultas" :href="route('pendings.index')" /></div>
                @endif
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-items-to-send" label="Ítems por enviar" :value="$number($summary['items_to_send'])" icon="bi-send-check" tone="warning" :hint="$number($summary['units_to_send']).' unidades'" :href="$canManage ? route('inventory-balances.assignment') : null" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-items-registered" label="Ítems registrados" :value="$number($summary['registered'])" icon="bi-plus-square" :show-change="true" :change="$summary['registered_change']" :compare="$compare" :neutral="true" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-items-fulfilled" label="Ítems cumplidos" :value="$number($summary['fulfilled'])" icon="bi-check2-all" tone="success" :show-change="true" :change="$summary['fulfilled_change']" :compare="$compare" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-items-days" label="Días promedio de envío" :value="$summary['average_days'] === null ? '—' : $summary['average_days'].' días'" icon="bi-stopwatch" tone="primary" :show-change="true" :change="$summary['average_days_change']" :compare="$compare" :lower-is-better="true" hint="Desde el registro hasta quedar cumplido" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-items-out-of-stock" label="Ítems agotados" :value="$number($summary['out_of_stock_items'])" icon="bi-slash-circle" tone="dark" :hint="'Registrados en '.$period->label()" /></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-xl-5"><x-indicators.chart id="chart-pharmacy-to-send" title="Ítems por enviar por sede" subtitle="Hoy, las sedes con más ítems"
                    :options="\App\Support\Indicators\ChartOptions::bar($byPoint['labels'], ['Ítems' => $byPoint['values']])" empty="No hay ítems por enviar." /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-pharmacy-status" title="Estado de los ítems" :subtitle="'Registrados en '.$period->label()"
                    :options="\App\Support\Indicators\ChartOptions::donut($byStatus['labels'], $byStatus['values'], ['secondary', 'success', 'warning', 'danger', 'dark'])" /></div>
                <div class="col-md-6 col-xl-4"><x-indicators.chart id="chart-pharmacy-fulfilled" :title="'Cumplidos por mes · '.$period->year" subtitle="Por fecha de envío"
                    :options="\App\Support\Indicators\ChartOptions::bar($byMonth['labels'], ['Cumplidos' => $byMonth['values']])" /></div>
            </div>
            <x-indicators.list id="list-pharmacy-oldest" title="Ítems por enviar más antiguos" icon="bi-send-check" :count="$summary['items_to_send']" :rows="count($oldest)"
                               :href="$canManage ? route('inventory-balances.assignment') : null" :headings="['Pendiente', 'Producto', 'Sede', 'Unidades', 'Días']" empty="No hay ítems por enviar.">
                @foreach ($oldest as $row)
                    <tr>
                        <td>@if ($canPendings)<a href="{{ route('pendings.show', $row['pending_id']) }}" wire:navigate>#{{ $row['pending_id'] }}</a>@else #{{ $row['pending_id'] }} @endif</td>
                        <td>{{ $row['product'] }}</td><td>{{ $row['destination'] }}</td><td>{{ $number($row['units']) }}</td>
                        <td><span @class(['badge', 'bg-danger' => $row['days'] > 15, 'bg-warning text-dark' => $row['days'] > 7 && $row['days'] <= 15, 'bg-secondary' => $row['days'] <= 7])>{{ $row['days'] }}</span></td>
                    </tr>
                @endforeach
            </x-indicators.list>
        </section>
    @endif

    @if ($canNewProducts || $canStockOuts)
        <section class="mb-4" id="indicators-pharmacy-other" aria-labelledby="indicators-pharmacy-other-title">
            <h5 class="dashboard-kpis-title" id="indicators-pharmacy-other-title"><i class="bi bi-clipboard-data" aria-hidden="true"></i> Productos nuevos y agotados <small class="text-body-secondary">· hoy</small></h5>
            <div class="row g-3">
                <div class="col-md-4 col-xl-3">
                    <div class="d-flex flex-column gap-3 h-100">
                        @if ($canNewProducts)
                            <x-dashboard.kpi id="kpi-new-products-open" label="Productos nuevos por atender" :value="$number($summary['new_products_open'])" icon="bi-bag-plus" tone="warning" hint="Sin asignar o parciales"
                                             :href="$canManageNewProducts ? route('new-products.management') : route('new-products.index')" />
                        @endif
                        @if ($canStockOuts)
                            <x-dashboard.kpi id="kpi-stock-outs" label="Agotados activos" :value="$number($summary['stock_outs'])" icon="bi-capsule" tone="dark" :href="route('stock-outs.index')" />
                        @endif
                    </div>
                </div>
                @if ($canNewProducts)
                    @php $openProducts = $indicators->openNewProductsList(); @endphp
                    <div class="col-md-8 col-xl-9">
                        <x-indicators.list id="list-new-products" title="Productos nuevos más antiguos" icon="bi-bag-plus" :count="$summary['new_products_open']" :rows="count($openProducts)"
                                           :href="$canManageNewProducts ? route('new-products.management') : route('new-products.index')" :headings="['Producto', 'Sede', 'Estado', 'Días']" empty="No hay solicitudes de productos nuevos por atender.">
                            @foreach ($openProducts as $row)
                                <tr><td>{{ $row['product'] }}</td><td>{{ $row['destination'] }}</td><td>{{ $row['status'] }}</td><td>{{ $row['days'] }}</td></tr>
                            @endforeach
                        </x-indicators.list>
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>

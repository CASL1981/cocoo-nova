<?php

use App\Enums\ProviderScope;
use App\Livewire\Indicators\IndicatorsPage;
use App\Models\ProviderLinkage;
use App\Support\Indicators\ProviderIndicators;
use App\Support\Indicators\PurchaseOrderIndicators;
use App\Support\Indicators\RequisitionIndicators;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Home → Indicadores Administrativo (2026-12-14): proveedores administrativos, requisiciones, órdenes de compra e
 * inventario. Cada bloque aparece solo con su permiso (Gate view-administrative-indicators = alguno de ellos).
 */
new #[Layout('layouts.app')] #[Title('Indicadores · Administrativo')] class extends IndicatorsPage
{
    protected function gate(): string
    {
        return 'view-administrative-indicators';
    }

    public function with(): array
    {
        $period = $this->period();
        $user = auth()->user();

        return [
            'period' => $period,
            'providers' => $user->can('administrative-providers-read') ? new ProviderIndicators(ProviderScope::Administrative, $period) : null,
            'sensitive' => Gate::allows('viewSensitiveReport', [ProviderLinkage::class, ProviderScope::Administrative]),
            'requisitions' => $user->can('supply-periods-read') ? new RequisitionIndicators($period) : null,
            'orders' => $user->can('purchase-orders-read') ? new PurchaseOrderIndicators($period) : null,
            'kardex' => $user->can('kardex-read'),
        ];
    }
};
?>

@php

    $number = fn (int|null $value): string => $value === null ? '—' : number_format($value, 0, ',', '.');
    $money = fn (int $value): string => '$ '.number_format($value, 0, ',', '.');
    $compare = $this->comparisonLabel();
@endphp

<div wire:loading.class="opacity-50">
    @include('livewire.indicators.partials.header', [
        'title' => 'Indicadores · Administrativo', 'icon' => 'bi-briefcase',
        'description' => 'Proveedores administrativos, requisiciones, órdenes de compra e inventario. Los indicadores del período usan el mes y año elegidos; los demás muestran la situación de hoy.',
    ])

    @if ($providers)
        @include('livewire.indicators.partials.providers', ['scope' => \App\Enums\ProviderScope::Administrative, 'indicators' => $providers])
    @endif

    @if ($requisitions)
        @php
            $summary = $requisitions->summary();
            $byMonth = $requisitions->byMonth();
            $byPoint = $requisitions->byServicePoint();
            $byCategory = $requisitions->byCategory();
            $unconfirmed = $requisitions->unconfirmedList();
            $awaiting = $requisitions->awaitingReviewList();
        @endphp
        <section class="mb-5" id="indicators-requisitions" aria-labelledby="indicators-requisitions-title">
            <h5 class="dashboard-kpis-title" id="indicators-requisitions-title"><i class="bi bi-basket" aria-hidden="true"></i> Requisiciones <small class="text-body-secondary">· enviadas en {{ $period->label() }}</small></h5>
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-made" label="Realizadas" :value="$number($summary['made'])" icon="bi-send" :show-change="true" :change="$summary['made_change']" :compare="$compare" :hint="$summary['closed'] ? $number($summary['closed']).' del sistema anterior' : null" :href="route('supply-periods.delivery-report')" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-fulfilled" label="Cumplidas" :value="$number($summary['fulfilled'])" icon="bi-check2-all" tone="success" :show-change="true" :change="$summary['fulfilled_change']" :compare="$compare" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-fulfillment" label="% de cumplimiento" :value="$summary['fulfillment'] === null ? '—' : $summary['fulfillment'].' %'" icon="bi-speedometer2" tone="success" :hint="$summary['fulfillment_previous'] !== null ? $summary['fulfillment_previous'].' % '.$compare : null" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-rejected" label="Rechazadas" :value="$number($summary['rejected'])" icon="bi-x-circle" tone="danger" :show-change="true" :change="$summary['rejected_change']" :compare="$compare" :lower-is-better="true" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-issue" label="Recibidas con novedad" :value="$number($summary['received_with_issue'])" icon="bi-exclamation-diamond" tone="warning" :show-change="true" :change="$summary['received_with_issue_change']" :compare="$compare" :lower-is-better="true" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-review" label="Esperan revisión" :value="$number($summary['awaiting_review'])" icon="bi-eye" tone="info" hint="Hoy, de todos los períodos" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-management" label="Aprobadas o en gestión" :value="$number($summary['approved'] + $summary['in_management'])" icon="bi-truck" tone="primary" :hint="$number($summary['approved']).' sin iniciar la gestión'" /></div>
                <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-requisitions-unconfirmed" label="Entregas sin confirmar" :value="$number($summary['unconfirmed_deliveries'])" icon="bi-hourglass" tone="warning" hint="Hoy: bloquean nuevas requisiciones" /></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-xl-6"><x-indicators.chart id="chart-requisitions-month" :title="'Requisiciones por mes · '.$period->year" subtitle="Realizadas y cumplidas, por mes de envío"
                    :options="\App\Support\Indicators\ChartOptions::bar($byMonth['labels'], ['Realizadas' => $byMonth['made'], 'Cumplidas' => $byMonth['fulfilled']])" empty="No hay requisiciones enviadas en el año." /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-requisitions-point" title="Por C.U." :subtitle="'Las de más requisiciones en '.$period->label()"
                    :options="\App\Support\Indicators\ChartOptions::bar($byPoint['labels'], ['Requisiciones' => $byPoint['values']], horizontal: true)" /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-requisitions-category" title="Por categoría" :subtitle="$period->label()"
                    :options="\App\Support\Indicators\ChartOptions::donut($byCategory['labels'], $byCategory['values'])" /></div>
            </div>
            <div class="row g-3">
                <div class="col-xl-6">
                    <x-indicators.list id="list-requisitions-unconfirmed" title="Entregas sin confirmar más antiguas" icon="bi-hourglass" :count="$summary['unconfirmed_deliveries']" :rows="count($unconfirmed)"
                                       :href="route('supply-periods.delivery-report')" :headings="['Requisición', 'Empleado', 'Entregada', 'Días']" empty="Todas las entregas están confirmadas.">
                        @foreach ($unconfirmed as $row)
                            <tr><td><a href="{{ route('my-requisitions.show', $row['id']) }}" wire:navigate>{{ $row['number'] }}</a></td><td>{{ $row['employee'] }}</td><td class="text-nowrap">{{ $row['date'] }}</td><td>{{ $row['days'] }}</td></tr>
                        @endforeach
                    </x-indicators.list>
                </div>
                <div class="col-xl-6">
                    <x-indicators.list id="list-requisitions-review" title="Enviadas sin revisar" icon="bi-eye" :count="$summary['awaiting_review']" :rows="count($awaiting)"
                                       :href="route('supply-periods.requisitions')" :headings="['Requisición', 'Empleado', 'Enviada', 'Días']" empty="No hay requisiciones esperando revisión.">
                        @foreach ($awaiting as $row)
                            <tr><td><a href="{{ route('my-requisitions.show', $row['id']) }}" wire:navigate>{{ $row['number'] }}</a></td><td>{{ $row['employee'] }}</td><td class="text-nowrap">{{ $row['date'] }}</td><td>{{ $row['days'] }}</td></tr>
                        @endforeach
                    </x-indicators.list>
                </div>
            </div>
        </section>
    @endif

    @if ($orders)
        @php
            $summary = $orders->summary();
            $byProvider = $orders->amountByProvider();
            $toApprove = $orders->toApproveList();
            $toReceive = $orders->toReceiveList();
        @endphp
        <section class="mb-5" id="indicators-purchase-orders" aria-labelledby="indicators-purchase-orders-title">
            <h5 class="dashboard-kpis-title" id="indicators-purchase-orders-title"><i class="bi bi-cart-check" aria-hidden="true"></i> Órdenes de compra</h5>
            <div class="row g-3 mb-3">
                <div class="col-xl-7">
                    <div class="row g-3">
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-amount" label="Valor aprobado (con IVA)" :value="$money($summary['amount'])" icon="bi-cash-stack" :show-change="true" :change="$summary['amount_change']" :compare="$compare" :neutral="true" /></div>
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-approved" label="Aprobadas" :value="$number($summary['approved'])" icon="bi-check-circle" tone="success" :show-change="true" :change="$summary['approved_change']" :compare="$compare" /></div>
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-to-approve" label="Por aprobar" :value="$number($summary['to_approve'])" icon="bi-pen" tone="warning" :hint="$number($summary['draft']).' en borrador'" :href="route('purchase-orders.index')" /></div>
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-to-receive" label="Por recibir" :value="$number($summary['to_receive'])" icon="bi-box-arrow-in-down" tone="info" /></div>
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-received" label="Recibidas completas" :value="$number($summary['received'])" icon="bi-box-seam" tone="success" :hint="'Aprobadas en '.$period->label()" /></div>
                        <div class="col-6 col-md-4"><x-dashboard.kpi id="kpi-orders-shortages" label="Cerradas con faltantes" :value="$number($summary['shortages'])" icon="bi-exclamation-triangle" tone="danger" /></div>
                    </div>
                </div>
                <div class="col-xl-5"><x-indicators.chart id="chart-orders-provider" title="Valor aprobado por proveedor" :subtitle="'Los de mayor valor en '.$period->label()"
                    :options="\App\Support\Indicators\ChartOptions::bar($byProvider['labels'], ['Valor' => $byProvider['values']], horizontal: true, money: true)" empty="No hay órdenes aprobadas en el período." /></div>
            </div>
            <div class="row g-3">
                <div class="col-xl-6">
                    <x-indicators.list id="list-orders-approve" title="Órdenes por aprobar" icon="bi-pen" :count="$summary['to_approve']" :rows="count($toApprove)" :href="route('purchase-orders.index')"
                                       :headings="['Orden', 'Proveedor', 'Total', 'Días']" empty="No hay órdenes esperando aprobación.">
                        @foreach ($toApprove as $row)
                            <tr><td><a href="{{ route('purchase-orders.show', $row['id']) }}" wire:navigate>{{ $row['number'] }}</a></td><td>{{ $row['provider'] }}</td><td class="text-end text-nowrap">{{ $money($row['total']) }}</td><td>{{ $row['days'] }}</td></tr>
                        @endforeach
                    </x-indicators.list>
                </div>
                <div class="col-xl-6">
                    <x-indicators.list id="list-orders-receive" title="Órdenes por recibir" icon="bi-box-arrow-in-down" :count="$summary['to_receive']" :rows="count($toReceive)" :href="route('purchase-orders.index')"
                                       :headings="['Orden', 'Proveedor', 'Total', 'Días aprobada']" empty="No hay órdenes pendientes de recibir.">
                        @foreach ($toReceive as $row)
                            <tr><td><a href="{{ route('purchase-orders.show', $row['id']) }}" wire:navigate>{{ $row['number'] }}</a></td><td>{{ $row['provider'] }}</td><td class="text-end text-nowrap">{{ $money($row['total']) }}</td><td>{{ $row['days'] }}</td></tr>
                        @endforeach
                    </x-indicators.list>
                </div>
            </div>
        </section>
    @endif

    @if ($kardex)
        @php $belowMinimum = \App\Support\Indicators\PurchaseOrderIndicators::belowMinimumList(); $belowCount = \App\Support\Indicators\PurchaseOrderIndicators::belowMinimumCount(); @endphp
        <section class="mb-4" id="indicators-kardex" aria-labelledby="indicators-kardex-title">
            <h5 class="dashboard-kpis-title" id="indicators-kardex-title"><i class="bi bi-box-seam" aria-hidden="true"></i> Inventario <small class="text-body-secondary">· hoy</small></h5>
            <div class="row g-3">
                <div class="col-md-4 col-xl-3">
                    <div class="d-flex flex-column gap-3 h-100">
                        <x-dashboard.kpi id="kpi-articles-below-minimum" label="En o bajo el mínimo" :value="$number($belowCount)" icon="bi-graph-down-arrow" tone="danger" :href="route('kardex.index')" />
                        <x-dashboard.kpi id="kpi-articles-stocked" label="Artículos con kardex" :value="$number(\App\Support\Indicators\PurchaseOrderIndicators::stockedArticles())" icon="bi-boxes" tone="secondary" />
                    </div>
                </div>
                <div class="col-md-8 col-xl-9">
                    <x-indicators.list id="list-articles-below-minimum" title="Artículos por reponer" icon="bi-graph-down-arrow" :count="$belowCount" :rows="count($belowMinimum)" :href="route('kardex.index')"
                                       :headings="['Código', 'Artículo', 'Saldo', 'Mínimo']" empty="Ningún artículo está en el stock mínimo.">
                        @foreach ($belowMinimum as $row)
                            <tr><td>{{ $row['code'] }}</td><td><a href="{{ route('kardex.show', $row['id']) }}" wire:navigate>{{ $row['name'] }}</a></td>
                                <td><span @class(['badge', 'bg-danger' => $row['stock'] === 0, 'bg-warning text-dark' => $row['stock'] > 0])>{{ $number($row['stock']) }}</span></td><td>{{ $number($row['min']) }}</td></tr>
                        @endforeach
                    </x-indicators.list>
                </div>
            </div>
        </section>
    @endif
</div>

{{--
    Bloque de proveedores de un proceso (App\Support\Indicators\ProviderIndicators). Lo usan las pantallas de
    indicadores de Administrativo y Compras. Variables: $scope (ProviderScope), $indicators (ProviderIndicators),
    $sensitive (puede ver datos PEP), $number (formateador), $compare (texto del comparativo), $period (IndicatorPeriod).
--}}
@php

    $summary = $indicators->summary();
    $prefix = $scope === \App\Enums\ProviderScope::Administrative ? 'administrative' : 'commercial';
    $show = fn (?int $linkageId): ?string => $linkageId ? route($scope->module().'.show', $linkageId) : null;
    $report = route($scope->module().'.report');
    $formStatus = $indicators->byFormStatus();
    $risk = $indicators->byRisk();
    $segment = $indicators->bySegment();
    $expirations = $indicators->expirationsByMonth();
@endphp

<section class="mb-5" id="indicators-{{ $prefix }}-providers" aria-labelledby="indicators-{{ $prefix }}-providers-title">
    <h5 class="dashboard-kpis-title" id="indicators-{{ $prefix }}-providers-title">
        <i class="bi bi-building" aria-hidden="true"></i> Proveedores {{ $scope->pluralLabel() }}
    </h5>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-total" label="Proveedores" :value="$number($summary['total'])" icon="bi-people" :hint="$number($summary['active']).' con vinculación activa'" :href="$report" /></div>
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-renewed" label="Renovados" :value="$number($summary['renewed'])" icon="bi-arrow-repeat" tone="success" :show-change="true" :change="$summary['renewed_change']" :compare="$compare" :hint="'FO-300-01 aprobados en '.$period->label()" /></div>
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-to-renew" label="Por renovar (60 días)" :value="$number($summary['to_renew'])" icon="bi-hourglass-split" tone="warning" :hint="$number($summary['to_renew_short']).' en los próximos 30 días'" /></div>
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-expired" label="FO-300-01 vencidos" :value="$number($summary['expired'])" icon="bi-calendar-x" tone="danger" :hint="$number($summary['current']).' vigentes'" /></div>
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-in-progress" label="FO-300-01 en trámite" :value="$number($summary['in_progress'])" icon="bi-file-earmark-text" tone="info" /></div>
        <div class="col-6 col-md-4 col-xl-3"><x-dashboard.kpi id="kpi-{{ $prefix }}-basic" label="Sin FO-300-01" :value="$number($summary['basic'])" icon="bi-person-lines-fill" tone="secondary" :hint="$scope === \App\Enums\ProviderScope::Administrative ? 'Básicos (bajo el tope de 2 SMMLV)' : 'Deben diligenciarlo'" /></div>
        <div class="col-6 col-md-4 col-xl-3">
            <x-dashboard.kpi id="kpi-{{ $prefix }}-pep" label="PEP" :value="$number($summary['pep'])" icon="bi-shield-exclamation" tone="dark" :hint="$number($summary['high_risk']).' de riesgo alto'"
                             :href="$sensitive ? route('provider-reports.pep') : null" />
        </div>
        @if ($summary['reevaluations_pending'] !== null && auth()->user()->can('provider-reevaluations-read'))
            <div class="col-6 col-md-4 col-xl-3">
                <x-dashboard.kpi id="kpi-{{ $prefix }}-reevaluations" label="Reevaluaciones pendientes" :value="$number($summary['reevaluations_pending'])" icon="bi-clipboard-check" tone="warning"
                                 :hint="'FO-400-38 de '.$period->year.' · '.$number($summary['without_criterion']).' sin criterio FO-400-37'" :href="route('provider-reevaluations.index')" />
            </div>
        @endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6 col-xl-3">
            <x-indicators.chart :id="'chart-'.$prefix.'-expirations'" title="Vencimientos de FO-300-01" subtitle="Formatos vigentes que vencen en los próximos 12 meses"
                                :options="\App\Support\Indicators\ChartOptions::bar($expirations['labels'], ['Vencen' => $expirations['values']])" empty="Ningún formato vigente vence en los próximos 12 meses." />
        </div>
        <div class="col-md-6 col-xl-3">
            <x-indicators.chart :id="'chart-'.$prefix.'-form-status'" title="Situación del FO-300-01" subtitle="Hoy, por proveedor"
                                :options="\App\Support\Indicators\ChartOptions::donut($formStatus['labels'], $formStatus['values'], ['success', 'danger', 'warning', 'secondary'])" />
        </div>
        <div class="col-md-6 col-xl-3">
            <x-indicators.chart :id="'chart-'.$prefix.'-segment'" :title="$segment['title']" subtitle="Vinculaciones activas"
                                :options="\App\Support\Indicators\ChartOptions::donut($segment['labels'], $segment['values'], $segment['colors'])" />
        </div>
        <div class="col-md-6 col-xl-3">
            <x-indicators.chart :id="'chart-'.$prefix.'-risk'" title="Nivel de riesgo" subtitle="Calculado en el FO-300-01"
                                :options="\App\Support\Indicators\ChartOptions::donut($risk['labels'], $risk['values'], ['danger', 'warning', 'success', 'secondary'])" />
        </div>
    </div>

    <div class="row g-3">
        @php $expiring = $indicators->expiringList(); @endphp
        <div class="col-xl-6">
            <x-indicators.list :id="'list-'.$prefix.'-expiring'" title="Por renovar en 60 días" icon="bi-hourglass-split" :count="$summary['to_renew']" :rows="count($expiring)"
                               :headings="['Proveedor', 'Vence', 'Días']" empty="Ningún formato vence en los próximos 60 días.">
                @foreach ($expiring as $row)
                    <tr><td><a href="{{ $show($row['linkage_id']) }}" wire:navigate>{{ $row['name'] }}</a></td><td class="text-nowrap">{{ $row['date'] }}</td>
                        <td><span @class(['badge', 'bg-danger' => $row['days'] <= 30, 'bg-warning text-dark' => $row['days'] > 30])>{{ $row['days'] }}</span></td></tr>
                @endforeach
            </x-indicators.list>
        </div>
        @php $expired = $indicators->expiredList(); @endphp
        <div class="col-xl-6">
            <x-indicators.list :id="'list-'.$prefix.'-expired'" title="FO-300-01 vencidos" icon="bi-calendar-x" :count="$summary['expired']" :rows="count($expired)"
                               :headings="['Proveedor', 'Venció', 'Días vencido']" empty="No hay formatos vencidos.">
                @foreach ($expired as $row)
                    <tr><td><a href="{{ $show($row['linkage_id']) }}" wire:navigate>{{ $row['name'] }}</a></td><td class="text-nowrap">{{ $row['date'] }}</td>
                        <td><span class="badge bg-danger">{{ abs($row['days']) }}</span></td></tr>
                @endforeach
            </x-indicators.list>
        </div>
        @php $inReview = $indicators->inReviewList(); @endphp
        <div class="col-xl-6">
            <x-indicators.list :id="'list-'.$prefix.'-in-review'" title="FO-300-01 en revisión" icon="bi-hourglass" :rows="count($inReview)"
                               :headings="['Proveedor', 'Etapa', 'Días desde el envío']" empty="No hay formatos esperando verificación ni aprobación.">
                @foreach ($inReview as $row)
                    <tr><td><a href="{{ $show($row['linkage_id']) }}" wire:navigate>{{ $row['name'] }}</a></td><td>{{ $row['status'] }}</td><td>{{ $row['days'] }}</td></tr>
                @endforeach
            </x-indicators.list>
        </div>
        @if ($sensitive)
            @php $pep = $indicators->pepWithoutComplianceList(); @endphp
            <div class="col-xl-6">
                <x-indicators.list :id="'list-'.$prefix.'-pep'" title="PEP sin visto bueno de cumplimiento" icon="bi-shield-exclamation" :rows="count($pep)" :href="route('provider-reports.pep')"
                                   :headings="['Proveedor', 'Estado del FO-300-01', 'Días']" empty="Todos los PEP tienen el visto bueno del oficial de cumplimiento.">
                    @foreach ($pep as $row)
                        <tr><td><a href="{{ $show($row['linkage_id']) }}" wire:navigate>{{ $row['name'] }}</a></td><td>{{ $row['status'] }}</td><td>{{ $row['days'] }}</td></tr>
                    @endforeach
                </x-indicators.list>
            </div>
        @endif
    </div>
</section>

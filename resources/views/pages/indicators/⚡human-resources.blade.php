<?php

use App\Livewire\Indicators\IndicatorsPage;
use App\Support\Indicators\ChartOptions;
use App\Support\Indicators\HumanResourcesIndicators;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/**
 * Home → Indicadores Talento Humano (2026-12-21): planta y rotación, contratos y seguridad social, composición,
 * formación, cumpleaños y evaluaciones. Sin salarios (decisión del usuario). Gate view-hr-indicators (lectura de
 * empleados, contratos o evaluaciones); cada bloque exige su propio permiso.
 */
new #[Layout('layouts.app')] #[Title('Indicadores · Talento Humano')] class extends IndicatorsPage
{
    protected function gate(): string
    {
        return 'view-hr-indicators';
    }

    public function with(): array
    {
        $user = auth()->user();

        return [
            'period' => $this->period(),
            'indicators' => new HumanResourcesIndicators($this->period()),
            'canEmployees' => $user->can('employees-read'),
            'canContracts' => $user->can('employee-contracts-read'),
            'canEvaluations' => $user->can('employee-evaluations-read'),
        ];
    }
};
?>

@php
    $number = fn (int|null $value): string => $value === null ? '—' : number_format($value, 0, ',', '.');
    $decimal = fn (float|null $value, int $decimals = 1): string => $value === null ? '—' : number_format($value, $decimals, ',', '.');
    $compare = $this->comparisonLabel();
    $months = $this->months();
@endphp

<div wire:loading.class="opacity-50">
    @include('livewire.indicators.partials.header', [
        'title' => 'Indicadores · Talento Humano', 'icon' => 'bi-people',
        'description' => 'Planta, contratos y evaluaciones. Ingresos, retiros, rotación y evaluaciones usan el período elegido; lo demás muestra la situación de hoy.',
    ])

    @if ($canEmployees || $canContracts)
        @php $staff = $indicators->staffSummary(); @endphp
        <section class="mb-5" id="indicators-hr-staff" aria-labelledby="indicators-hr-staff-title">
            <h5 class="dashboard-kpis-title" id="indicators-hr-staff-title"><i class="bi bi-people" aria-hidden="true"></i> Planta y rotación</h5>
            <div class="row g-3">
                @if ($canEmployees)
                    <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-active" label="Empleados activos" :value="$number($staff['active'])" icon="bi-people" tone="primary" hint="Hoy" :href="route('employees.index')" /></div>
                @endif
                @if ($canContracts)
                    <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-hires" label="Ingresos" :value="$number($staff['hires'])" icon="bi-person-plus" tone="success" :show-change="true" :change="$staff['hires_change']" :compare="$compare" :neutral="true" hint="Contratos con ingreso en el período" /></div>
                    <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-retirements" label="Retiros" :value="$number($staff['retirements'])" icon="bi-person-dash" tone="danger" :show-change="true" :change="$staff['retirements_change']" :compare="$compare" :lower-is-better="true" hint="Contratos terminados en el período" /></div>
                    <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-turnover" label="Rotación" :value="$staff['turnover'] === null ? '—' : $decimal($staff['turnover']).' %'" icon="bi-arrow-repeat" tone="warning" :show-change="true" :change="$staff['turnover_change']" :compare="$compare" :lower-is-better="true" hint="Retiros sobre la planta promedio" /></div>
                @endif
            </div>
        </section>
    @endif

    @if ($canContracts)
        @php
            $contracts = $indicators->contractSummary();
            $byType = $indicators->contractsByType();
            $reasons = $indicators->retirementReasons();
            $seniority = $indicators->seniorityRanges();
            $risk = $indicators->arlRiskLevels();
            $expiring = $indicators->expiringList();
        @endphp
        <section class="mb-5" id="indicators-hr-contracts" aria-labelledby="indicators-hr-contracts-title">
            <h5 class="dashboard-kpis-title" id="indicators-hr-contracts-title"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Contratos y seguridad social</h5>
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-contracts-active" label="Contratos activos" :value="$number($contracts['active'])" icon="bi-file-earmark-check" tone="primary" hint="Hoy" :href="route('employee-contracts.index')" /></div>
                <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-expiring" label="Por vencer (60 días)" :value="$number($contracts['expiring'])" icon="bi-hourglass-split" tone="warning" :hint="$number($contracts['expiring_soon']).' en 30 días · término fijo'" /></div>
                <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-without-contract" label="Activos sin contrato" :value="$number($contracts['without_contract'])" icon="bi-file-earmark-x" tone="danger" hint="Empleados activos sin contrato activo" /></div>
                <div class="col-6 col-md-3"><x-dashboard.kpi id="kpi-hr-without-social-security" label="Sin seguridad social vigente" :value="$number($contracts['without_social_security'])" icon="bi-shield-exclamation" tone="dark" hint="Contratos activos sin novedad vigente" /></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-hr-contract-types" title="Contratos por tipo" subtitle="Activos hoy"
                    :options="ChartOptions::donut($byType['labels'], $byType['values'], ['primary', 'info', 'success', 'warning'])" empty="No hay contratos activos." /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-hr-arl-risk" title="Nivel de riesgo ARL" subtitle="Seguridad social vigente"
                    :options="ChartOptions::donut($risk['labels'], $risk['values'], ['success', 'info', 'warning', 'danger', 'dark', 'secondary'])" empty="No hay novedades vigentes." /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-hr-seniority" title="Antigüedad" subtitle="Empleados activos, desde el ingreso"
                    :options="ChartOptions::bar($seniority['labels'], ['Empleados' => $seniority['values']])" empty="No hay empleados activos." /></div>
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-hr-retirement-reasons" title="Motivos de retiro" :subtitle="'Retiros de '.$period->label()"
                    :options="ChartOptions::bar($reasons['labels'], ['Retiros' => $reasons['values']], horizontal: true)" empty="No hubo retiros en el período." /></div>
            </div>
            <x-indicators.list id="list-hr-expiring" title="Contratos a término fijo por vencer" icon="bi-hourglass-split" :count="$contracts['expiring']" :rows="count($expiring)"
                               :href="route('employee-contracts.index')" :headings="['Empleado', 'Cargo', 'Terminación', 'Días']" empty="No hay contratos por vencer en los próximos 60 días.">
                @foreach ($expiring as $row)
                    <tr>
                        <td><a href="{{ route('employee-contracts.show', $row['uuid']) }}" wire:navigate>{{ $row['name'] }}</a></td>
                        <td>{{ $row['position'] }}</td><td>{{ $row['end_date'] }}</td>
                        <td><span @class(['badge', 'bg-danger' => $row['days'] <= 15, 'bg-warning text-dark' => $row['days'] > 15 && $row['days'] <= 30, 'bg-secondary' => $row['days'] > 30])>{{ $row['days'] }}</span></td>
                    </tr>
                @endforeach
            </x-indicators.list>
        </section>
    @endif

    @if ($canEmployees)
        @php
            $byPoint = $indicators->byServicePoint();
            $byProcess = $indicators->byProcess();
            $byGender = $indicators->byGender();
            $byAge = $indicators->byAgeRange();
            $education = $indicators->educationLevels();
            $birthdays = $indicators->birthdays();
        @endphp
        <section class="mb-5" id="indicators-hr-composition" aria-labelledby="indicators-hr-composition-title">
            <h5 class="dashboard-kpis-title" id="indicators-hr-composition-title"><i class="bi bi-diagram-3" aria-hidden="true"></i> Composición de la planta <small class="text-body-secondary">· hoy</small></h5>
            <div class="row g-3 mb-3">
                <div class="col-xl-6"><x-indicators.chart id="chart-hr-service-points" title="Empleados por sede" subtitle="Las sedes con más empleados activos"
                    :options="ChartOptions::bar($byPoint['labels'], ['Empleados' => $byPoint['values']])" empty="No hay empleados activos." /></div>
                <div class="col-xl-6"><x-indicators.chart id="chart-hr-processes" title="Empleados por proceso" subtitle="Según el proceso del cargo"
                    :options="ChartOptions::bar($byProcess['labels'], ['Empleados' => $byProcess['values']], horizontal: true)" empty="No hay empleados activos." /></div>
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6 col-xl-3"><x-indicators.chart id="chart-hr-gender" title="Por sexo"
                    :options="ChartOptions::donut($byGender['labels'], $byGender['values'], ['danger', 'primary', 'info', 'secondary'])" empty="No hay empleados activos." /></div>
                <div class="col-md-6 col-xl-4"><x-indicators.chart id="chart-hr-age" title="Por rango de edad" subtitle="Años cumplidos a hoy"
                    :options="ChartOptions::bar($byAge['labels'], ['Empleados' => $byAge['values']])" empty="No hay empleados activos." /></div>
                <div class="col-xl-5"><x-indicators.chart id="chart-hr-education" title="Formación académica" subtitle="Nivel más alto con título obtenido"
                    :options="ChartOptions::bar($education['labels'], ['Empleados' => $education['values']], horizontal: true)" empty="No hay empleados activos." /></div>
            </div>
            <x-indicators.list id="list-hr-birthdays" :title="'Cumpleaños de '.mb_strtolower($months[$indicators->birthdayMonth()])" icon="bi-cake2" :count="count($birthdays)" :rows="count($birthdays)"
                               :headings="['Día', 'Empleado', 'Sede', 'Cumple']" empty="Nadie cumple años en este mes.">
                @foreach ($birthdays as $row)
                    <tr>
                        <td>{{ $row['day'] }}</td>
                        <td><a href="{{ route('employees.show', $row['id']) }}" wire:navigate>{{ $row['name'] }}</a></td>
                        <td>{{ $row['service_point'] }}</td><td>{{ $row['age'] }} años</td>
                    </tr>
                @endforeach
            </x-indicators.list>
        </section>
    @endif

    @if ($canEvaluations)
        @php
            $evaluations = $indicators->evaluationSummary();
            $levels = $indicators->evaluationsByLevel();
        @endphp
        <section class="mb-4" id="indicators-hr-evaluations" aria-labelledby="indicators-hr-evaluations-title">
            <h5 class="dashboard-kpis-title" id="indicators-hr-evaluations-title"><i class="bi bi-clipboard-check" aria-hidden="true"></i> Evaluaciones de desempeño</h5>
            <div class="row g-3">
                <div class="col-md-5 col-xl-4">
                    <div class="d-flex flex-column gap-3 h-100">
                        <x-dashboard.kpi id="kpi-hr-evaluations" label="Evaluaciones realizadas" :value="$number($evaluations['count'])" icon="bi-clipboard-check" tone="primary" :show-change="true" :change="$evaluations['count_change']" :compare="$compare" />
                        <x-dashboard.kpi id="kpi-hr-evaluation-average" label="Resultado promedio" :value="$decimal($evaluations['average'], 2)" icon="bi-star-half" tone="success" :show-change="true" :change="$evaluations['average_change']" :compare="$compare" hint="Escala de 1,00 a 5,00" />
                        <x-dashboard.kpi id="kpi-hr-without-evaluation" label="Activos sin evaluación" :value="$number($evaluations['without_evaluation'])" icon="bi-person-exclamation" tone="warning" :hint="'Sin evaluación en '.$period->year" />
                    </div>
                </div>
                <div class="col-md-7 col-xl-8"><x-indicators.chart id="chart-hr-evaluation-levels" title="Evaluaciones por nivel" :subtitle="'Realizadas en '.$period->label()"
                    :options="ChartOptions::donut($levels['labels'], $levels['values'], $levels['colors'])" empty="No hay evaluaciones en el período." /></div>
            </div>
        </section>
    @endif
</div>

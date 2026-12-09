{{-- FO-400-38 v4 · Reevaluación de proveedores de bienes / servicios (ReevaluationPdf). --}}
@php
    $provider = $reevaluation->linkage->provider;
    $number = fn (float $value) => number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
    $draft = $reevaluation->isDraft();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $form['code'] }} · {{ $provider->name }}</title>
    <style>
        @page { margin: 28px 30px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #000; padding: 3px 4px; vertical-align: middle; }
        .no-border td { border: none; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .title { font-size: 11px; font-weight: bold; text-align: center; }
        .shade { background: #d9d9d9; font-weight: bold; }
        .light { background: #f2f2f2; }
        .section { margin-top: 8px; }
        .logo { max-height: 46px; max-width: 120px; }
        .mark { font-size: 10px; font-weight: bold; }
        .draft { position: fixed; top: 300px; left: 80px; font-size: 90px; color: rgba(200, 0, 0, 0.12); transform: rotate(-30deg); }
        .text { white-space: pre-line; text-align: justify; }
    </style>
</head>
<body>
    @if ($draft)<div class="draft">BORRADOR</div>@endif

    <table>
        <tr>
            <td rowspan="2" class="center" style="width: 20%">@if ($logo)<img src="{{ $logo }}" class="logo" alt="">@else {{ $company->legal_name }} @endif</td>
            <td colspan="3" class="title">{{ $form['title'] }}</td>
        </tr>
        <tr>
            <td class="center"><span class="bold">Código</span><br>{{ $form['code'] }}</td>
            <td class="center"><span class="bold">Versión</span><br>{{ $form['version'] }}</td>
            <td class="center"><span class="bold">Fecha de emisión</span><br>{{ $form['issued_on'] }}</td>
        </tr>
    </table>

    <table class="section">
        <tr>
            <td class="shade" style="width: 14%">PROVEEDOR:</td>
            <td style="width: 36%">{{ $provider->name }}<br><span style="font-size: 7.5px">NIT {{ $provider->identification }}</span></td>
            <td class="shade center" style="width: 8%">BIEN</td>
            <td class="center mark" style="width: 4%">{{ $reevaluation->supply_type->value === 'good' ? 'X' : '' }}</td>
            <td class="shade center" style="width: 10%">SERVICIO</td>
            <td class="center mark" style="width: 4%">{{ $reevaluation->supply_type->value === 'service' ? 'X' : '' }}</td>
            <td class="shade" style="width: 12%">B/S que PROVEE:</td>
            <td>{{ $reevaluation->supply_description }}</td>
        </tr>
    </table>

    <table class="section">
        <tr><td colspan="2" class="shade center">EVALUACIÓN DESPUÉS DE LA COMPRA O PRESTACIÓN DEL SERVICIO · CRITERIOS DE DESEMPEÑO</td></tr>
        @foreach ($reevaluation->items as $item)
            <tr>
                <td class="bold" style="width: 35%">{{ $item->name }}</td>
                <td>{{ $item->description }}</td>
            </tr>
        @endforeach
    </table>

    <table class="section">
        <tr>
            <td class="shade center" rowspan="2">CRITERIOS PARA CALIFICACIÓN DE DESEMPEÑO</td>
            <td class="shade center" style="width: 9%">Escala obtenida</td>
            <td class="shade center" style="width: 9%">Puntaje sobre 100</td>
            <td class="shade center" style="width: 9%">Puntaje real</td>
            <td class="shade center" style="width: 9%">Puntaje máximo</td>
        </tr>
        <tr>
            <td class="shade center">A</td>
            <td class="shade center">B</td>
            <td class="shade center">A x B</td>
            <td class="shade center">B x Emáx</td>
        </tr>
        @foreach ($reevaluation->items as $item)
            <tr>
                <td style="padding: 0">
                    @php
                        // Tres parámetros más las escalas intermedias que tengan descripción (ej. 2 y 3).
                        $parameters = $item->parameters();
                        $cellWidth = round(100 / count($parameters), 2);
                    @endphp
                    <table>
                        <tr><td colspan="{{ count($parameters) }}" class="bold light" style="border-width: 0 0 1px 0">{{ $loop->iteration }}. {{ $item->name }}</td></tr>
                        <tr>
                            @foreach ($parameters as $value => $label)
                                <td class="center" style="width: {{ $cellWidth }}%; border-width: 0 {{ $loop->last ? 0 : 1 }}px 1px 0; {{ $item->scale === $value ? 'background:#fff2cc;font-weight:bold;' : '' }}">{{ $label }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($parameters as $value => $label)
                                <td class="center" style="border-width: 0 {{ $loop->last ? 0 : 1 }}px 0 0; {{ $item->scale === $value ? 'background:#fff2cc;font-weight:bold;' : '' }}">Escala {{ $value }}</td>
                            @endforeach
                        </tr>
                    </table>
                </td>
                <td class="center mark">{{ $item->scale ?? '' }}</td>
                <td class="center">{{ $item->weight }}</td>
                <td class="center">{{ $item->scale === null ? '' : $item->points() }}</td>
                <td class="center">{{ $item->maxPoints() }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="right bold">Totales</td>
            <td></td>
            <td class="center bold">{{ $reevaluation->items->sum('weight') }}</td>
            <td class="center bold">{{ $reevaluation->items->sum(fn ($item) => $item->points()) }}</td>
            <td class="center bold">{{ $reevaluation->items->sum(fn ($item) => $item->maxPoints()) }}</td>
        </tr>
    </table>

    <table class="section">
        <tr>
            <td class="shade center" style="width: 14%">Resultado</td>
            <td class="shade center" style="width: 16%">Calificación</td>
            <td class="shade center" style="width: 25%">Calificación proveedor</td>
            <td class="shade center" style="width: 15%">Fecha</td>
            <td class="shade center">Total proveedor = puntaje real ÷ puntaje máximo × 100</td>
        </tr>
        @foreach ($results as $result)
            <tr>
                <td class="center">{{ $result->range() }}</td>
                <td class="center {{ $grade && $grade['result'] === $result ? 'bold' : '' }}" style="{{ $grade && $grade['result'] === $result ? 'background:#fff2cc' : '' }}">{{ $result->label() }}</td>
                @if ($loop->first)
                    <td rowspan="3" class="center mark">{{ $grade ? $number($grade['score']).' · '.$grade['result']->label() : '' }}</td>
                    <td rowspan="3" class="center">{{ $reevaluation->evaluated_on->format('d/m/Y') }}</td>
                    <td rowspan="3" class="center mark">{{ $grade ? $number($grade['score']) : '' }}</td>
                @endif
            </tr>
        @endforeach
    </table>

    <table class="section">
        <tr><td class="shade">CRITERIOS CONDICIONADOS</td></tr>
        <tr><td class="text" style="height: 30px">{{ $reevaluation->conditions }}</td></tr>
    </table>

    <table class="section">
        <tr><td class="shade">OBSERVACIONES</td></tr>
        <tr><td class="text" style="height: 60px">{{ $reevaluation->observations }}</td></tr>
    </table>

    @if ($reevaluation->finalized_at)
        <p style="margin-top: 6px; font-size: 7.5px">Finalizada el {{ $reevaluation->finalized_at->format('d/m/Y H:i') }} por {{ $reevaluation->finalizer?->fullName() }}.</p>
    @endif
</body>
</html>

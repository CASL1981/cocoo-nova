{{-- Reporte de novedad de ingreso del funcionario (copia de la plantilla del sistema anterior, doc/Novelty/entry.blade.php;
     datos desde NoveltyEntryPdf::data(): empleado, contrato y la novedad del ingreso). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 32mm 20mm 22mm 20mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #000; margin: 0; }
        header { position: fixed; top: -24mm; left: 0; right: 0; }
        header table { width: 100%; border-collapse: collapse; }
        header td { vertical-align: middle; border-bottom: 1px solid #FF0000; padding-bottom: 4px; }
        .title { font-size: 15px; font-weight: bold; text-align: center; }
        .intro { margin: 0 0 6px; font-size: 11.5px; }
        table.data { width: 100%; border-collapse: separate; border-spacing: 0 3px; }
        table.data td { padding: 3px 5px; vertical-align: top; }
        table.data td.label { width: 32%; }
        table.data td.value { border: 1px solid #808080; }
        .name { font-size: 15px; font-weight: bold; }
        .section { margin-top: 10px; font-weight: bold; font-size: 12.5px; border-bottom: 1px solid #808080; padding-bottom: 2px; }
        .signature { padding-top: 45px; }
        .signature .role { font-weight: bold; font-size: 12px; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td style="width: 30%;">@if ($logo)<img src="{{ $logo }}" style="max-height: 55px; max-width: 190px;">@endif</td>
                <td class="title">REPORTE DE NOVEDAD DE INGRESO DEL FUNCIONARIO</td>
            </tr>
        </table>
    </header>

    <p class="intro">Para los trámites y registros pertinentes se indica el ingreso del funcionario, cuya información se indica a continuación:</p>

    <table class="data">
        <tr><td class="label">Nombre:</td><td class="name">{{ $worker['name'] }}</td></tr>
        <tr><td class="label">Identificación:</td><td class="value">{{ $worker['identification'] }}</td></tr>
        <tr><td class="label">Nacimiento:</td><td class="value">{{ $worker['birth'] }}</td></tr>
        <tr><td class="label">Tipo de sangre:</td><td class="value">{{ $worker['blood_type'] }}</td></tr>
        <tr><td class="label">Teléfono móvil:</td><td class="value">{{ $worker['mobile_phone'] }}</td></tr>
        <tr><td class="label">Teléfono (otro):</td><td class="value">{{ $worker['other_phone'] }}</td></tr>
        <tr><td class="label">Correo electrónico:</td><td class="value">{{ $worker['email'] }}</td></tr>
    </table>

    <div class="section">Dirección de residencia</div>
    <table class="data">
        <tr><td class="label">Dirección</td><td class="value">{{ $residence['address'] }}</td></tr>
        <tr><td class="label">Barrio</td><td class="value">{{ $residence['neighborhood'] }}</td></tr>
        <tr><td class="label">Ciudad de residencia</td><td class="value">{{ $residence['city'] }}</td></tr>
        <tr><td class="label">Departamento de residencia</td><td class="value">{{ $residence['department'] }}</td></tr>
        <tr><td class="label">Estrato</td><td class="value">{{ $residence['stratum'] }}</td></tr>
        <tr><td class="label">Tipo vivienda</td><td class="value">{{ $residence['housing_type'] }}</td></tr>
        <tr><td class="label">Estado civil</td><td class="value">{{ $residence['marital_status'] }}</td></tr>
        <tr><td class="label">Hijos</td><td class="value">{{ $residence['children'] }}</td></tr>
    </table>

    <div class="section">Información laboral</div>
    <table class="data">
        <tr><td class="label">Cargo del funcionario</td><td class="value">{{ $labor['position'] }}</td></tr>
        <tr><td class="label">Centro de operación</td><td class="value">{{ $labor['service_point'] }}</td></tr>
        <tr><td class="label">Tipo contrato</td><td class="value">{{ $labor['contract_type'] }}</td></tr>
        <tr><td class="label">Fecha de contratación</td><td class="value">{{ $labor['hiring_date'] }}</td></tr>
        <tr><td class="label">Fecha de terminación</td><td class="value">{{ $labor['end_date'] }}</td></tr>
        <tr><td class="label">Periodo de prueba</td><td class="value">{{ $labor['probation'] }}</td></tr>
        <tr><td class="label">Jornada</td><td class="value">{{ $labor['work_schedule'] }}</td></tr>
        <tr><td class="label">Salario</td><td class="value">{{ $labor['salary'] }}</td></tr>
        <tr><td class="label">EPS</td><td class="value">{{ $security['eps'] }}</td></tr>
        <tr><td class="label">ARL</td><td class="value">{{ $security['arl'] }}</td></tr>
        <tr><td class="label">Nivel de riesgo</td><td class="value">{{ $security['risk'] }}</td></tr>
        <tr><td class="label">Pensión</td><td class="value">{{ $security['pension'] }}</td></tr>
        <tr><td class="label">Fondo de cesantías</td><td class="value">{{ $security['severance'] }}</td></tr>
    </table>

    <div class="signature">
        <span class="role">COORDINADOR DE TALENTO HUMANO</span><br>
        <span>{{ $employer }}</span>
    </div>
</body>
</html>

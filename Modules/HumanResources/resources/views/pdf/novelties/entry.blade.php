{{-- Reporte de novedad de ingreso del funcionario. Replica el formato definido (doc/Novelty/Reporte de novedad de
     ingreso.pdf, revisado el 2026-12-21) en una sola hoja carta: logo y título, recuadro para la foto, etiquetas pequeñas
     a la izquierda y cada dato en su recuadro. Datos desde NoveltyEntryPdf::data(): empleado, contrato y la novedad del
     ingreso. La fecha de generación y "Página X de Y" las escribe NoveltyEntryPdf::render() al pie. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 28pt 64pt 46pt 37pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7pt; color: #000; margin: 0; }
        table { border-collapse: separate; border-spacing: 0; }
        .head td { vertical-align: middle; }
        .head .title { font-size: 12.5pt; font-weight: bold; padding-left: 10pt; }
        .intro { margin: 8pt 0 6pt; font-size: 7pt; }
        td { padding: 0; }
        .rows { width: 100%; border-spacing: 0 2.6pt; }
        .rows td { vertical-align: middle; }
        .label { font-size: 7pt; padding-left: 4pt; }
        .box { border: 0.6pt solid #808080; font-size: 8.5pt; height: 12pt; padding: 0.5pt 3pt; }
        .joiner { text-align: center; font-size: 7pt; }
        .name { font-size: 11pt; font-weight: bold; }
        .photo { border: 0.8pt dotted #808080; width: 118pt; height: 146pt; text-align: center; }
        .photo img { max-width: 116pt; max-height: 144pt; margin-top: 1pt; }
        .section { font-size: 7.5pt; font-weight: bold; padding: 2pt 0 0 4pt; }
        .closing { margin-top: 2pt; font-size: 7pt; }
        /* Espacio justo para firmar sin pasar a otra hoja (2026-12-21). */
        .signature { margin-top: 20pt; font-size: 7pt; line-height: 7pt; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td style="width: 118pt;">@if ($logo)<img src="{{ $logo }}" style="max-height: 26pt; max-width: 118pt;">@endif</td>
            <td class="title">Reporte de novedad de ingreso del funcionario</td>
        </tr>
    </table>

    <div class="intro">Para los trámites y registros pertinentes se indica el ingreso del funcionario, cuya información se indica a continuación:</div>

    {{-- Recuadro de la foto (la del empleado, o vacío para pegarla a mano) y datos personales a su derecha. --}}
    <table style="width: 100%;">
        <tr>
            <td style="width: 140pt; vertical-align: top; padding-top: 3pt;"><div class="photo">@if ($photo)<img src="{{ $photo }}" alt="">@endif</div></td>
            <td style="vertical-align: top;">
                <table class="rows">
                    <tr>
                        <td class="label" style="width: 62pt;">Nombre</td>
                        <td class="name" colspan="3">{{ $worker['name'] }}</td>
                    </tr>
                    <tr>
                        <td class="label">Identificación</td>
                        <td class="box" style="width: 96pt;">{{ $worker['identification'] }}</td>
                        <td class="joiner" style="width: 26pt;">de</td>
                        <td class="box">{{ $worker['identification_place'] }}</td>
                    </tr>
                    <tr>
                        <td class="label">Nacimiento</td>
                        <td class="box">{{ $worker['birth_date'] }}</td>
                        <td class="joiner">en</td>
                        <td class="box">{{ $worker['birth_place'] }}</td>
                    </tr>
                </table>
                <table class="rows" style="margin-top: 4pt;">
                    <tr><td class="label" style="width: 118pt;">Tipo de sangre</td><td><div class="box" style="width: 82pt;">{{ $worker['blood_type'] }}</div></td></tr>
                    <tr><td class="label">Teléfono fijo</td><td class="box">{{ $worker['landline'] }}</td></tr>
                    <tr><td class="label">Teléfono móvil</td><td class="box">{{ $worker['mobile_phone'] }}</td></tr>
                    <tr><td class="label">Teléfono (otro)</td><td class="box">{{ $worker['other_phone'] }}</td></tr>
                    <tr><td class="label">Correo electrónico</td><td class="box">{{ $worker['email'] }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section">Dirección de residencia</div>
    <table class="rows">
        <tr><td class="label" style="width: 141pt;">Dirección de residencia</td><td class="box">{{ $residence['address'] }}</td></tr>
        <tr><td class="label">Barrio</td><td class="box">{{ $residence['neighborhood'] }}</td></tr>
        <tr><td class="label">Ciudad de residencia</td><td class="box">{{ $residence['city'] }}</td></tr>
        <tr><td class="label">Departamento de residencia</td><td class="box">{{ $residence['department'] }}</td></tr>
        <tr><td class="label">Estrato socioeconómico</td><td class="box">{{ $residence['stratum'] }}</td></tr>
        <tr><td class="label">Tipo de vivienda</td><td class="box">{{ $residence['housing_type'] }}</td></tr>
        <tr><td class="label">Estado civil</td><td class="box">{{ $residence['marital_status'] }}</td></tr>
        <tr><td class="label">Número de hijos</td><td class="box">{{ $residence['children'] }}</td></tr>
    </table>

    <div class="section">Información laboral</div>
    <table class="rows">
        <tr><td class="label" style="width: 141pt;">Cargo del funcionario</td><td class="box">{{ $labor['position'] }}</td></tr>
        <tr><td class="label">Centro de operación</td><td class="box">{{ $labor['service_point'] }}</td></tr>
        <tr><td class="label">Tipo de contratación</td><td class="box">{{ $labor['contract_type'] }}</td></tr>
        <tr><td class="label">Fecha de contratación</td><td class="box">{{ $labor['hiring_date'] }}</td></tr>
        <tr><td class="label">Fecha de terminación</td><td class="box">{{ $labor['end_date'] }}</td></tr>
        <tr><td class="label">Periodo de Prueba</td><td class="box">{{ $labor['probation'] }}</td></tr>
        <tr><td class="label">Salario</td><td class="box">{{ $labor['salary'] }}</td></tr>
        <tr><td class="label">EPS</td><td class="box">{{ $security['eps'] }}</td></tr>
        <tr><td class="label">ARL</td><td class="box">{{ $security['arl'] }}</td></tr>
        <tr><td class="label">Nivel de Riesgo</td><td class="box">{{ $security['risk'] }}</td></tr>
        <tr><td class="label">Fondo de pensiones</td><td class="box">{{ $security['pension'] }}</td></tr>
        <tr><td class="label">Fondo de cesantías</td><td class="box">{{ $security['severance'] }}</td></tr>
    </table>

    <div class="closing">Atentamente,</div>
    <div class="signature">
        COORDINADOR DE TALENTO HUMANO<br>
        {{ $employer }}
    </div>
</body>
</html>

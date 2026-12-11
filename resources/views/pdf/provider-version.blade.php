{{--
    PDF de una versión del formato de vinculación y actualización de proveedores. Reproduce el
    formato físico vigente según el tipo de persona (PersonType::form()):
      - Natural: doc/FO-300-01 VINCULACIÓN Y ACTUALIZACIÓN PERSONA NATURAL PROVEEDOR V10.pdf (2 páginas).
      - Jurídica: doc/FO-300-37 VINCULACIÓN Y ACTUALIZACIÓN PERSONA JURÍDICA PROVEEDOR V11.pdf (3 páginas).
    Los textos fijos se copian literalmente del formato (incluida su redacción).

    Variables: $version (ProviderVersion con relaciones), $company (CompanySettings), $logo (data URI
    o null) y $sensitive (bool: incluye información financiera, PEP y grupo de protección).
--}}
@use('App\Enums\IdentityDocumentType', 'Doc')
@use('App\Enums\PepType')
@use('App\Enums\ProviderRequestType')
@use('App\Enums\ProviderScope')
@use('App\Enums\ResidenceZone')
@use('App\Enums\RiskLevel')
@use('App\Enums\SignatureStep')
@php
    $form = $version->person_type->form();
    $natural = $version->isNatural();

    $date = fn ($value) => $value?->format('d/m/Y') ?? '';
    $money = fn ($value) => $value === null ? '' : number_format((float) $value, 0, ',', '.');
    // Casilla del formato: marcada (☒) o vacía (☐) con su texto.
    $box = fn (bool $checked, string $label = '') => '<span class="opt">'.($checked ? '&#9746;' : '&#9744;').'&nbsp;'.str_replace(' ', '&nbsp;', e($label)).'</span> ';
    $yesNo = fn (?bool $value) => $box($value === true, 'Si').$box($value === false, 'No');
    // Fecha en las casillas dd / mm / año del formato.
    $dmy = fn ($value) => $value
        ? '<span class="dmy">'.$value->format('d').'</span><span class="dmy">'.$value->format('m').'</span><span class="dmy">'.$value->format('Y').'</span>'
        : '<span class="dmy ph">dd</span><span class="dmy ph">mm</span><span class="dmy ph">año</span>';

    $reserved = 'Información reservada (Ley 1581 de 2012): requiere permiso para ver datos sensibles.';
    $belongsToGroup = $version->belongsToProtectionGroup();
    $scopes = $version->provider->linkages->pluck('scope');
    $segment = $version->provider->linkages->firstWhere('scope', ProviderScope::Commercial)?->commercial_segment;
    // Cuenta en moneda extranjera (solo si la posee).
    $account = $version->has_foreign_accounts
        ? ['country' => $version->foreignAccountCountry?->name, 'bank' => $version->foreign_account_bank, 'type' => $version->foreign_account_type]
        : ['country' => null, 'bank' => null, 'type' => null];

    // Firmas del espacio reservado: nombre, cargo (guardado al firmar), fecha y observaciones.
    $approvalNames = $version->approvals->map(fn ($approval) => $approval->user?->fullName());
    $approvalPositions = $version->approvals->map(fn ($approval) => $approval->user_position);
    $approvalDates = $version->approvals->map(fn ($approval) => $date($approval->approved_at));
    $approvalNotes = $version->approvals->map(fn ($approval) => $approval->observations);
    if ($version->is_pep && $version->hasManagementApproval()) {
        $approvalNames->push('Gerencia: '.$version->managementSigner?->fullName());
        $approvalPositions->push($version->management_position);
        $approvalDates->push($date($version->management_signed_on));
        $approvalNotes->push($version->management_observations);
    }
    $join = fn ($values) => $values->filter()->map(fn ($value) => e($value))->join('<br>');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $form['code'] }} {{ $version->identification }} v{{ $version->number }}</title>
    <style>
        @page { margin: 2.4cm 1.1cm 1cm 1.1cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6pt; color: #000; }

        /* Encabezado del formato, repetido en cada página */
        header { position: fixed; top: -2.15cm; left: 0; right: 0; height: 1.9cm; }
        header table { width: 100%; border-collapse: collapse; }
        header td { vertical-align: middle; }
        .logo { width: 22%; }
        .logo img { max-height: 1.6cm; max-width: 3.6cm; }
        .logo-text { font-size: 11pt; font-weight: bold; color: #0b7fc1; }
        .heading { width: 56%; text-align: center; font-weight: bold; font-size: 6.8pt; line-height: 1.35; }
        .code { width: 22%; text-align: right; font-size: 6.4pt; line-height: 1.35; }

        footer { position: fixed; bottom: -0.7cm; left: 0; right: 0; font-size: 5.6pt; color: #777; text-align: center; }

        /* Celdas del formato */
        table.f { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .f td, .f th { border: 0.5pt solid #000; padding: 1px 3px; vertical-align: middle; word-wrap: break-word; }
        .bar { background: #000; color: #fff; font-weight: bold; text-align: left; }
        .bar-c { background: #000; color: #fff; font-weight: bold; text-align: center; }
        .sub { background: #3f3f3f; color: #fff; font-weight: bold; }
        .l { background: #d9d9d9; font-weight: bold; text-align: center; font-size: 5.6pt; }
        .ll { background: #d9d9d9; font-weight: bold; text-align: left; }
        .dark { background: #a6a6a6; font-weight: bold; }
        .note { font-size: 6pt; }
        .it { font-style: italic; }
        .c { text-align: center; }
        .r { text-align: right; }
        .tall td { height: 13px; }
        .row-l td { height: 11px; }
        .sign { height: 1.1cm; text-align: center; color: #555; }
        .obs { height: 1cm; vertical-align: top !important; }
        .role { background: #d9d9d9; font-weight: bold; font-size: 5.8pt; text-align: center; }
        .box { font-size: 8pt; }
        .opt { margin-right: 6px; }
        .dmy { display: inline-block; width: 30%; text-align: center; }
        .ph { color: #aaa; }
        .declaration { font-size: 5.6pt; padding: 2px 8px 3px 18px !important; border-top: none !important; border-bottom: none !important; }
        .declaration p { margin: 2px 0 0 0; }
        .page-break { page-break-before: always; }

        /* Sello de firma electrónica (modelo doc/modelo de firma.png) */
        .stamp {
            margin: 3px 4px; padding: 2px 6px 3px 9px; text-align: left; color: #111;
            border-left: 1.4pt solid #1d3f91; border-top: 1.4pt solid #1d3f91; border-bottom: 1.4pt solid #1d3f91;
            border-top-left-radius: 9px; border-bottom-left-radius: 9px;
        }
        .stamp-title { font-size: 5.4pt; color: #555; }
        .stamp-name { font-size: 7.6pt; font-weight: bold; }
        .stamp-line { font-size: 5.8pt; font-weight: bold; }
        .stamp-position { font-size: 5.4pt; }
        .stamp-foot { font-size: 5.2pt; color: #333; text-align: right; }
        .sign-signed { height: auto; padding: 1px 2px !important; vertical-align: top !important; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td class="logo">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="Logo">
                    @else
                        <span class="logo-text">{{ $company->legal_name }}</span>
                    @endif
                </td>
                <td class="heading">
                    {{ $form['title'] }}<br>
                    PROVEEDORES<br>
                    {{-- Razón social de Datos de la empresa (2026-12-10: antes fija). --}}
                    {{ mb_strtoupper($company->legal_name) }}
                </td>
                <td class="code">
                    Código:{{ $form['code'] }}<br>
                    Versión:{{ $form['version'] }}<br>
                    Fecha de emisión:{{ $form['issued_on'] }}<br>
                    &nbsp;{{-- "Página: X de Y" lo escribe ProviderShow::downloadPdf() sobre el lienzo de DomPDF. --}}
                </td>
            </tr>
        </table>
    </header>

    <footer>
        Generado por Cocoo Nova el {{ now()->format('d/m/Y H:i') }} · Solicitud n.º {{ $version->number }} · Estado: {{ $version->status->label() }}
    </footer>

    {{-- TIPO DE SOLICITUD --}}
    <table class="f">
        <tr><td class="bar-c">TIPO DE SOLICITUD</td></tr>
        <tr>
            <td class="c">
                {!! $box($version->request_type === ProviderRequestType::Linkage, 'Vinculación') !!}
                &nbsp;&nbsp;&nbsp;&nbsp;
                {!! $box($version->request_type === ProviderRequestType::Update, 'Actualización de datos') !!}
            </td>
        </tr>
        <tr><td class="bar">1. INFORMACIÓN DEL PROVEEDOR</td></tr>
    </table>

    @if ($natural)
        {{-- ═══════════════════════ PERSONA NATURAL (FO-300-01 V10) ═══════════════════════ --}}
        <table class="f tall">
            <colgroup><col style="width: 13%"><col style="width: 20%"><col style="width: 14%"><col style="width: 22%"><col style="width: 12%"><col style="width: 19%"></colgroup>
            <tr>
                <td class="l">Nombres y apellidos</td><td>{{ $version->name }}</td>
                <td class="l">Tipo de identificación</td>
                <td>@foreach (Doc::forPeople() as $type){!! $box($version->document_type === $type, $type->value) !!}@endforeach</td>
                <td class="l">Número de identificación</td><td>{{ $version->identification }}</td>
            </tr>
            <tr>
                <td class="l">Fecha de expedición del documento de identificación</td><td>{!! $dmy($version->document_issued_on) !!}</td>
                <td class="l">Nacionalidad (para CE o PAS)</td><td>{{ $version->nationality?->name }}</td>
                <td class="l">Pais de Residencia</td><td>{{ $version->country?->name }}</td>
            </tr>
            <tr>
                <td class="l">Fecha de nacimiento</td><td>{!! $dmy($version->birth_date) !!}</td>
                <td class="l">Departamento de nacimiento</td><td>{{ $version->birthDepartment?->name }}</td>
                <td class="l">Municipio de nacimiento</td><td>{{ $version->birthMunicipality?->name }}</td>
            </tr>
            <tr>
                <td class="l">Nivel de educación</td><td>{{ $version->education_level }}</td>
                <td class="l">Departamento de domicilio</td><td>{{ $version->department?->name }}</td>
                <td class="l">Municipio de domicilio</td><td>{{ $version->municipality?->name }}</td>
            </tr>
            <tr>
                <td class="l">Dirección de domicilio</td><td>{{ $version->address }}</td>
                <td class="l">Teléfono/Celular</td><td>{{ $version->phone }}</td>
                <td class="l">Zona</td>
                <td>{!! $box($version->residence_zone === ResidenceZone::Rural, 'Rural') !!}{!! $box($version->residence_zone === ResidenceZone::Urban, 'Urbana') !!}</td>
            </tr>
            <tr>
                <td class="l">¿Pertenece a algún grupo de protección especial constitucional?</td>
                <td>{!! $sensitive ? $yesNo($belongsToGroup) : '<span class="ph">Reservado</span>' !!}</td>
                <td class="l">Grupo</td>
                <td>{{ $sensitive && $belongsToGroup ? $version->protectionGroupsLabel() : '' }}</td>
                <td class="l">Si aplica otro grupo protección especial describa cual:</td>
                <td>{{ $sensitive ? $version->protection_group_other : '' }}</td>
            </tr>
            <tr>
                <td class="l">Correo electronico</td><td>{{ $version->email }}</td>
                <td class="l">Ocupación</td><td>{{ $version->occupation }}</td>
                <td class="l">Otro, ¿Cuál?:</td><td>{{ $version->occupation_other }}</td>
            </tr>
            <tr><td colspan="6" class="sub">INFORMACION DE LA EMPRESA DONDE LABORA PERSONA NATURAL (SI APLICA)</td></tr>
            <tr>
                <td class="l">Nombre de la Empresa donde labora</td><td>{{ $version->employer_name }}</td>
                <td class="l">Descripción de la actividad economica</td><td>{{ $version->employer_activity }}</td>
                <td class="l">CIIU de la empresa</td><td>{{ $version->employerEconomicActivity?->code }}</td>
            </tr>
            <tr><td colspan="6" class="sub">APLICA PARA &nbsp;MENORES DE EDAD</td></tr>
            <tr>
                <td class="l">Nombre del representante</td><td colspan="3">{{ $version->minor_representative_name }}</td>
                <td class="l">Identificación</td><td>{{ $version->minor_representative_identification }}</td>
            </tr>
        </table>

        <table class="f tall">
            <colgroup><col style="width: 13%"><col style="width: 20%"><col style="width: 14%"><col style="width: 22%"><col style="width: 12%"><col style="width: 19%"></colgroup>
            <tr><td colspan="6" class="bar">2. DECLARACIÓN DE INGRESOS</td></tr>
            @if ($sensitive)
                <tr>
                    <td class="l">Ingresos mensuales (*)</td><td>{{ $money($version->monthly_income) }}</td>
                    <td class="l">Valor de otros ingresos</td><td>{{ $money($version->other_income) }}</td>
                    <td class="l">¿Cuál actividad?(**)</td><td>{{ $version->other_income_activity }}</td>
                </tr>
                <tr><td colspan="6" class="l note" style="font-weight: normal;">Nota: (*) Ingresos mensuales derivados de la actividad principal. (**) Especifique la actividad adicional de la cual obtiene los otros ingresos indicados.</td></tr>
                <tr><td colspan="6" class="sub">OPERACIONES EN MONEDA EXTRANJERA</td></tr>
                <tr>
                    <td class="l">¿Realiza operaciones en moneda extranjera?</td><td>{!! $yesNo($version->foreign_currency_operations) !!}</td>
                    <td class="l">¿Cuáles?</td><td>{{ $version->foreign_currency_detail }}</td>
                    <td class="l">¿Posee cuentas en moneda extranjera?</td><td>{!! $yesNo($version->has_foreign_accounts) !!}</td>
                </tr>
                <tr>
                    <td class="l">Si la respuesta es si, mencione: Pais</td><td>{{ $account['country'] }}</td>
                    <td class="l">Entidad Financiera</td><td>{{ $account['bank'] }}</td>
                    <td class="l">Tipo de Cuenta</td><td>{{ $account['type'] }}</td>
                </tr>
            @else
                <tr><td colspan="6" class="c ph">{{ $reserved }}</td></tr>
            @endif
        </table>

        <table class="f tall">
            <colgroup><col style="width: 13%"><col style="width: 20%"><col style="width: 14%"><col style="width: 22%"><col style="width: 12%"><col style="width: 19%"></colgroup>
            <tr><td colspan="6" class="bar">3. CONTROL PARA PERSONAS POLÍTICAMENTE EXPUESTAS- PEP</td></tr>
            @if ($sensitive)
                <tr>
                    <td class="l">¿Administra recursos públicos ?</td><td>{!! $yesNo($version->manages_public_resources) !!}</td>
                    <td class="l">¿Es una persona políticamente expuesta - PEP?</td><td>{!! $yesNo($version->declares_pep) !!}</td>
                    <td class="l">Cargo público</td><td>{{ $version->public_office }}</td>
                </tr>
                <tr>
                    <td class="l">Fecha de inicio en el cargo PEP</td><td>{{ $date($version->pep_starts_on) }}</td>
                    <td class="l">Fecha de finalización en el cargo PEP o si sigue vigente</td>
                    <td>{{ $version->hasPublicOffice() ? ($date($version->pep_ends_on) ?: 'Vigente') : '' }}</td>
                    <td class="l">¿Tiene relación* con PEP?</td><td>{!! $yesNo($version->has_pep_relationship) !!}</td>
                </tr>
                <tr>
                    <td class="l">TIPO DE PEP</td>
                    <td colspan="5">
                        @foreach (PepType::cases() as $pepType){!! $box($version->pep_type === $pepType, $pepType->label()) !!}@endforeach
                    </td>
                </tr>
            @endif
        </table>
        @if ($sensitive)
            @php
                // Grupo básico familiar con Es PEP / Cargo / Fecha de finalización; la persona PEP con quien
                // tiene relación es una de estas filas (is_pep). Mínimo 5 filas, como el formato.
                $relatives = $version->pepRelatives->map(fn ($relative) => [
                    'type' => $relative->document_type?->label(), 'number' => $relative->identification, 'name' => $relative->name,
                    'relationship' => $relative->relationship, 'pep' => $relative->is_pep, 'office' => $relative->public_office,
                    'ends' => $relative->is_pep ? ($date($relative->pep_ends_on) ?: 'Vigente') : '',
                ]);
            @endphp
            <table class="f row-l">
                <colgroup><col style="width: 13%"><col style="width: 13%"><col style="width: 17%"><col style="width: 13%"><col style="width: 12%"><col style="width: 12%"><col style="width: 20%"></colgroup>
                <tr><td colspan="7" class="it note">Nota:Relacione su grupo básico familiar como PEP ( Padres, esposo/esposa, &nbsp;Suegros, Hijos, Yerno/Nuera, Abuelos, Hermanos, Cuñados y Nietos), según aplique y en caso de tener *relación &nbsp;con un PEP, diligencie las casillas: Es PEP/Cargo del PEP/Fecha de finalización en el cargo PEP.</td></tr>
                <tr>
                    <td class="l">Tipo de documento</td><td class="l">Número de documento</td><td class="l">Nombre y apellidos</td>
                    <td class="l">Parentezco/Relación*</td><td class="l">Es PEP (Persona Públicamente Expuesta)</td><td class="l">Cargo del PEP</td>
                    <td class="l">Fecha de finalización en el cargo PEP<br>(Si continúa desempeñando el cargo, indique 'Vigente')</td>
                </tr>
                @foreach ($relatives->pad(max(5, $relatives->count()), null) as $row)
                    <tr>
                        <td>{{ $row['type'] ?? '' }}</td><td>{{ $row['number'] ?? '' }}</td><td>{{ $row['name'] ?? '' }}</td>
                        <td>{{ $row['relationship'] ?? '' }}</td><td class="c">{!! $yesNo($row['pep'] ?? null) !!}</td>
                        <td>{{ $row['office'] ?? '' }}</td><td>{{ $row['ends'] ?? '' }}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <table class="f tall"><tr><td class="c ph">{{ $reserved }}</td></tr></table>
        @endif

        @include('pdf.partials.provider-contacts', ['title' => '4. CONTACTOS (Detalle en esta sección los contactos relacionados o aquellos que cumplan funciones similares. En caso de no existir, favor de indicar \'NO APLICA\'.)'])

        <div class="page-break"></div>
        @include('pdf.partials.provider-declarations', ['title' => '4. DECLARACIONES Y AUTORIZACIONES', 'signTitle' => '5.EN CONSTANCIA DE COMPRENSIÓN Y CONFORMIDAD CON TODO LO ANTERIOR, SE FIRMA:', 'signLabel' => 'Firma'])
        @include('pdf.partials.provider-annexes', ['items' => [
            'Fotocopia del documento de identificación',
            'Certificado de existencia y representación legal con vigencia no mayor a 3 meses (si aplica)',
            'Registro único tributario (RUT)',
            'Politicas de devolución (aplica para proveedores de medicamentos y dispositivos medicos)',
        ]])
    @else
        {{-- ═══════════════════════ PERSONA JURÍDICA (FO-300-37 V11) ═══════════════════════ --}}
        <table class="f tall">
            <colgroup><col style="width: 12%"><col style="width: 21%"><col style="width: 16%"><col style="width: 20%"><col style="width: 9%"><col style="width: 22%"></colgroup>
            <tr>
                <td class="l">Razón social</td><td>{{ $version->name }}</td>
                <td class="l">NIT (Sin DV))</td><td>{{ $version->identification }}</td>
                <td class="l">País de constitución de la persona jurídica</td><td>{{ $version->country?->name }}</td>
            </tr>
            <tr>
                <td class="l">Dirección</td><td>{{ $version->address }}</td>
                <td class="l">Departamento</td><td>{{ $version->department?->name }}</td>
                <td class="l">Municipio</td><td>{{ $version->municipality?->name }}</td>
            </tr>
            <tr>
                <td class="l">Correo electrónico</td><td>{{ $version->email }}</td>
                <td class="l">Teléfono/Celular</td><td>{{ $version->phone }}</td>
                <td class="l">CIIU</td><td>{{ $version->economicActivity?->code }}</td>
            </tr>
            <tr>
                <td class="l">Actividad económica</td><td>{{ $version->economic_activity_description }}</td>
                <td class="l">Régimen tributario</td><td>{{ $version->tax_regime }}</td>
                <td class="l">Tipo de empresa</td>
                <td>
                    @php $companyTypes = ['Privada', 'Pública', 'Mixta', 'Unión temporal']; @endphp
                    @foreach ($companyTypes as $type){!! $box(mb_strtolower((string) $version->company_type) === mb_strtolower($type), $type) !!}@endforeach
                    @if ($version->company_type && ! in_array(mb_strtolower($version->company_type), array_map('mb_strtolower', $companyTypes), true))
                        {!! $box(true, $version->company_type) !!}
                    @endif
                </td>
            </tr>
            <tr>
                <td class="l">Nombre completo del representante legal</td><td>{{ $version->legal_representative_name }}</td>
                <td class="l">Tipo de identificación del representante legal</td>
                <td>@foreach (Doc::forLegalRepresentative() as $type){!! $box($version->legal_representative_document_type === $type, $type->value) !!}@endforeach</td>
                <td class="l">Número de identificación</td><td>{{ $version->legal_representative_identification }}</td>
            </tr>
        </table>

        <table class="f row-l">
            <colgroup><col style="width: 12%"><col style="width: 21%"><col style="width: 16%"><col style="width: 16%"><col style="width: 16%"><col style="width: 19%"></colgroup>
            <tr><td colspan="6" class="bar">Información de propietarios,consorciados o accionistas (Personas jurídicas de derecho privado)</td></tr>
            <tr>
                <td colspan="6" class="ll" style="font-weight: normal;">
                    Diligenciar Nombre o razón social y N° de identificación de los accionistas,consorciados o propietarios que tengan una participación directa o indirecta mayor o igual al (5%) del capital social, aporte o participación.<br>
                    <strong>Nota:</strong> en caso de requerir más espacio para el registro de propietarios, consorciados o accionistas, se debe adjuntar un anexo que contenga la totalidad de los datos solicitados en las casillas.
                </td>
            </tr>
            <tr>
                <td class="l">Tipo de Identificación</td><td class="l">Número de Identificación</td><td class="l">Nombre completo/Razón Social</td>
                <td class="l">Representante Legal (RL)</td><td class="l">No.Identificación del Representale Legal (RL)</td><td class="l">Porcentaje de participación (%)</td>
            </tr>
            @foreach ($version->shareholders->pad(max(5, $version->shareholders->count()), null) as $shareholder)
                <tr>
                    <td>{{ $shareholder?->document_type->value }}</td><td>{{ $shareholder?->identification }}</td><td>{{ $shareholder?->name }}</td>
                    <td>{{ $shareholder?->legal_representative_name }}</td><td>{{ $shareholder?->legal_representative_identification }}</td>
                    <td class="c">{{ $shareholder ? number_format((float) $shareholder->ownership_percentage, 2, ',', '.') : '' }}</td>
                </tr>
            @endforeach
        </table>

        <table class="f">
            <tr><td class="bar">2. INFORMACIÓN FINANCIERA ($)</td></tr>
        </table>
        @if ($sensitive)
            <table class="f tall">
                <colgroup><col style="width: 34%"><col style="width: 24%"><col style="width: 10%"><col style="width: 32%"></colgroup>
                <tr><td class="ll">Ingresos mensuales derivados de su actividad principal</td><td>$ {{ $money($version->monthly_income) }}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">Otros ingresos no operacionales</td><td>$ {{ $money($version->other_income) }}</td><td class="l">Concepto:</td><td>{{ $version->other_income_activity }}</td></tr>
                <tr><td class="ll">Otros ingresos no operacionales o derivados de otra actividad</td><td>$ {{ $money($version->other_activity_income) }}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">Total de activos</td><td>$ {{ $money($version->total_assets) }}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">Total de pasivos</td><td>$ {{ $money($version->total_liabilities) }}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">Total de patrimonio</td><td>$ {{ $money($version->total_equity) }}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">¿La PJ se encuentra actualmente en algún proceso de ley de insolvencia?</td><td>{!! $yesNo($version->in_insolvency) !!}</td><td colspan="2" style="border: none;"></td></tr>
                <tr><td class="ll">¿Realiza operaciones en moneda extranjera?</td><td>{!! $yesNo($version->foreign_currency_operations) !!}</td><td class="l">¿Cuáles?</td><td>{{ $version->foreign_currency_detail }}</td></tr>
                <tr><td class="ll">¿Posee cuentas en moneda extranjera?</td><td>{!! $yesNo($version->has_foreign_accounts) !!}</td><td colspan="2" style="border: none;"></td></tr>
            </table>
            <table class="f tall">
                <colgroup><col style="width: 20%"><col style="width: 14%"><col style="width: 14%"><col style="width: 20%"><col style="width: 12%"><col style="width: 20%"></colgroup>
                <tr>
                    <td class="ll">Si la respuesta es si, mencione: Pais</td><td>{{ $account['country'] }}</td>
                    <td class="l">Entidad Financiera</td><td>{{ $account['bank'] }}</td>
                    <td class="l">Tipo de Cuenta</td><td>{{ $account['type'] }}</td>
                </tr>
            </table>
        @else
            <table class="f tall"><tr><td class="c ph">{{ $reserved }}</td></tr></table>
        @endif

        <table class="f tall">
            <colgroup><col style="width: 15%"><col style="width: 17%"><col style="width: 20%"><col style="width: 15%"><col style="width: 13%"><col style="width: 20%"></colgroup>
            <tr><td colspan="6" class="bar">3. CONTROL DE PERSONAS POLÍTICAMENTE EXPUESTAS- PEP</td></tr>
            @if ($sensitive)
                <tr>
                    <td class="l">¿Administra recursos públicos ?</td><td>{!! $yesNo($version->manages_public_resources) !!}</td>
                    <td class="l">¿Es una persona políticamente expuesta - PEP?</td><td>{!! $yesNo($version->declares_pep) !!}</td>
                    <td class="l">Cargo público</td><td>{{ $version->public_office }}</td>
                </tr>
                <tr>
                    <td class="l">Fecha de inicio en el cargo PEP</td><td>{{ $date($version->pep_starts_on) }}</td>
                    <td class="l">Fecha de finalización en el cargo PEP &nbsp;o si sigue vigente</td>
                    <td colspan="3">{{ $version->hasPublicOffice() ? ($date($version->pep_ends_on) ?: 'Vigente') : '' }}</td>
                </tr>
                <tr><td colspan="6" class="l">Relacione su grupo básico familiar como PEP ( Padres, esposo/esposa, &nbsp;Suegros, Hijos, Yerno/Nuera, Abuelos, Hermanos, Cuñados y Nietos), según aplique.</td></tr>
                <tr>
                    <td class="l">Tipo de documento</td><td class="l">Número de documento</td>
                    <td colspan="2" class="l">Nombres y apellidos</td><td colspan="2" class="l">Parentezco</td>
                </tr>
                @foreach ($version->pepRelatives->pad(max(3, $version->pepRelatives->count()), null) as $relative)
                    <tr>
                        <td>{{ $relative?->document_type?->label() }}</td><td>{{ $relative?->identification }}</td>
                        <td colspan="2">{{ $relative?->name }}</td><td colspan="2">{{ $relative?->relationship }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="l">¿Tiene relación* con PEP?</td><td colspan="5">{!! $yesNo($version->has_pep_relationship) !!}</td>
                </tr>
                <tr><td colspan="6" class="l">Nota: en caso de tener *relación ( Padres, esposo/esposa, &nbsp;Suegros, Hijos, Yerno/Nuera, Abuelos, Hermanos, Cuñados y Nietos) con un PEP, indique:</td></tr>
                <tr>
                    <td class="l">Nombre del PEP</td><td>{{ $version->pep_relation_name }}</td>
                    <td class="l">Identificación del PEP</td><td>{{ $version->pep_relation_identification }}</td>
                    <td class="l">Cargo del PEP</td><td>{{ $version->pep_relation_office }}</td>
                </tr>
                <tr>
                    <td class="l">Fecha de inicio en el cargo PEP</td><td>{{ $date($version->pep_relation_starts_on) }}</td>
                    <td class="l">Fecha de finalización en el cargo PEP &nbsp;o si sigue vigente</td>
                    <td>{{ $version->has_pep_relationship ? ($date($version->pep_relation_ends_on) ?: 'Vigente') : '' }}</td>
                    <td class="l">Relación</td><td>{{ $version->pep_relation_relationship }}</td>
                </tr>
            @else
                <tr><td colspan="6" class="c ph">{{ $reserved }}</td></tr>
            @endif
        </table>

        <div class="page-break"></div>
        @include('pdf.partials.provider-contacts', ['title' => '4. CONTACTOS (Detalle en esta sección los contactos relacionados o aquellos que cumplan funciones similares. En caso de no existir, favor de indicar \'NO APLICA\').'])
        @include('pdf.partials.provider-declarations', ['title' => '5. DECLARACIONES Y AUTORIZACIONES', 'signTitle' => '6.EN CONSTANCIA DE COMPRENSIÓN Y CONFORMIDAD CON TODO LO ANTERIOR, SE FIRMA:', 'signLabel' => 'Firma del Representante Legal'])
        @include('pdf.partials.provider-annexes', ['items' => [
            'Fotocopia del documento de identificación del represenante legal',
            'Certificado de existencia y representación legal con vigencia no mayor a 3 meses',
            'Registro único tributario (RUT)',
            'Politicas de devolución (aplica para proveedores de medicamentos y dispositivos medicos)',
        ]])
        <div class="page-break"></div>
    @endif

    {{-- ESPACIO RESERVADO PARA USO EXCLUSIVO DE LA EMPRESA (común, con las diferencias de cada formato) --}}
    <table class="f tall">
        <colgroup><col style="width: 13%"><col style="width: 15%"><col style="width: 14%"><col style="width: 15%"><col style="width: 43%"></colgroup>
        <tr><td colspan="5" class="bar-c">ESPACIO RESERVADO PARA USO EXCLUSIVO DE {{ mb_strtoupper($company->legal_name) }}</td></tr>
        <tr>
            <td class="ll">Nivel de riesgo</td>
            <td colspan="2">
                {!! $box($version->risk_level === RiskLevel::High, 'Alto') !!}{!! $box($version->risk_level === RiskLevel::Medium, 'Medio') !!}{!! $box($version->risk_level === RiskLevel::Low, 'Bajo') !!}
            </td>
            <td class="l">Nota:</td>
            <td class="note">Los proveedores considerados PEP, serán riesgo alto, las personas naturales no PEP riesgo medio, las personas juridicas no PEP riesgo bajo</td>
        </tr>
        <tr>
            <td class="ll">Tipo de proveedor</td>
            <td>{!! $box($scopes->contains(ProviderScope::Administrative), 'Administrativo') !!}</td>
            <td>{!! $box($scopes->contains(ProviderScope::Commercial), 'Comercial') !!}</td>
            @if ($natural)
                <td colspan="2" style="border-top: none; border-right: none; border-bottom: none;"></td>
            @else
                <td class="l">Segmento Comercial<br>(Si aplica):</td><td>{{ $segment }}</td>
            @endif
        </tr>
        @unless ($natural)
            <tr><td colspan="5" class="note">Nota: Todos los proveedores PEP serán considerados riego alto, las personas naturales no PEP riesgo medio y personas jurídicas no PEP riesgo bajo</td></tr>
        @endunless
    </table>

    <table class="f">
        <colgroup><col style="width: 7%"><col style="width: 27%"><col style="width: 7%"><col style="width: 24%"><col style="width: 7%"><col style="width: 28%"></colgroup>
        <tr><td colspan="6" class="bar-c">VERIFICACIÓN DE LA INFORMACIÓN / APROBACIÓN DE VINCULACIÓN-ACTUALIZACION</td></tr>
        <tr>
            <td colspan="6" class="note">
                Nota: **** El funcionario que realice la gestión de la viculación/actualización será el encargado de firmar en el campo de responsable de la verificación<br>
                Nota: La firma de vinculación no será requerida para actualizaciones digitales.{{ $natural ? '' : ' El campo correspondiente no se habilitará para este canal' }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="dark">Firma responsable de la verificación/actualización{{ $natural ? ' ' : '' }}(****)</td>
            <td colspan="2" class="dark">Firma verificación oficial de cumplimiento (*****){{ $natural ? ' (si aplica)' : ',si aplica' }}</td>
            <td colspan="2" class="dark">Firma responsable de aprobación de vinculación/actualización{{ $natural ? ' ' : '' }}(*****){{ $natural ? '' : ' proveedores' }}</td>
        </tr>
        <tr>
            {{-- Firma electrónica con su sello; las firmas anteriores a la firma con contraseña conservan el texto. --}}
            @php
                $verifySignature = $version->signatureFor(SignatureStep::Verify);
                $complianceSignature = $version->signatureFor(SignatureStep::Compliance);
                $approvalSignatures = $version->approvals
                    ->mapWithKeys(fn ($approval) => ['Aprobación '.mb_strtolower($approval->scope->label()) => $version->signatureFor(SignatureStep::approvalFor($approval->scope))])
                    ->put('Gerencia', $version->signatureFor(SignatureStep::Management))
                    ->filter();
            @endphp
            <td colspan="2" class="sign {{ $verifySignature ? 'sign-signed' : '' }}">
                @if ($verifySignature)
                    @include('pdf.partials.signature-stamp', ['electronic' => $verifySignature])
                @else
                    {{ $version->verified_at ? 'Verificado en el sistema' : '' }}
                @endif
            </td>
            <td colspan="2" class="sign {{ $complianceSignature ? 'sign-signed' : '' }}">
                @if ($complianceSignature)
                    @include('pdf.partials.signature-stamp', ['electronic' => $complianceSignature])
                @else
                    {{ $version->compliance_at ? 'Revisado en el sistema' : ($version->is_pep ? '' : 'No aplica') }}
                @endif
            </td>
            <td colspan="2" class="sign {{ $approvalSignatures->isNotEmpty() ? 'sign-signed' : '' }}">
                @forelse ($approvalSignatures as $caption => $approvalSignature)
                    @include('pdf.partials.signature-stamp', ['electronic' => $approvalSignature, 'caption' => $approvalSignatures->count() > 1 ? $caption : null])
                @empty
                    {{ $version->approvals->isNotEmpty() ? 'Aprobado en el sistema' : '' }}
                @endforelse
            </td>
        </tr>
        <tr>
            <td class="dark">Nombre</td><td>{{ $version->verifier?->fullName() }}</td>
            <td class="dark">Nombre</td><td>{{ $version->compliance_at ? $version->complianceOfficer?->fullName() : '' }}</td>
            <td class="dark">Nombre</td><td>{!! $join($approvalNames) !!}</td>
        </tr>
        <tr>
            <td class="dark">Cargo</td><td>{{ $version->verified_position }}</td>
            <td class="dark">Cargo</td><td>{{ $version->compliance_at ? $version->compliance_position : '' }}</td>
            <td class="dark">Cargo</td><td>{!! $join($approvalPositions) !!}</td>
        </tr>
        <tr>
            <td class="dark">Fecha</td><td>{{ $date($version->verified_at) }}</td>
            <td class="dark">Fecha</td><td>{{ $date($version->compliance_at) }}</td>
            <td class="dark">Fecha</td><td>{!! $join($approvalDates) !!}</td>
        </tr>
        {{-- Línea propia del sistema (no está en el formato físico; 2026-12-10): fecha de consulta en listas restrictivas. --}}
        <tr>
            <td colspan="6">
                <strong>Consulta en listas restrictivas ({{ $natural ? 'persona natural' : 'representante legal y accionistas' }}):</strong>
                {{ $version->restrictive_lists_checked_on?->format('d/m/Y') }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="dark">Observaciones (Indicar los datos relevantes de la {{ $natural ? 'verificación' : 'verifiación' }})</td>
            <td colspan="2" class="dark">Observaciones</td>
            <td colspan="2" class="dark">Observaciones</td>
        </tr>
        <tr>
            <td colspan="2" class="obs">{{ $version->verification_observations }}</td>
            <td colspan="2" class="obs">{{ $version->compliance_observations }}</td>
            <td colspan="2" class="obs">{!! $join($approvalNotes) !!}</td>
        </tr>
        <tr>
            <td colspan="6" class="note it">
                @if ($natural)
                    Nota: (*****) &nbsp;La Dirección Comercial/Coordinador de Compras aprueba la vinculación de proveedores comerciales. La Dirección Administrativa aprueba la vinculación de proveedores administrativos. Si el proveedor es considerado PEP (Persona políticamente expuesta) será la Gerencia quien apruebe la vinculación previa,verificación del oficial de cumplimiento. Este proceso se &nbsp;podrá llevar a cabo o dar continuidad electrónicamente.De acuerdo con el Decreto 830 de 2021, si han transcurrido más de dos (2) años desde la finalización de su cargo público, usted ya no será considerado Persona Políticamente Expuesta (PEP) para efectos de este formulario. No obstante, en caso de poseer una cuenta en el exterior, deberá informar el país, la entidad financiera y el tipo de cuenta. Este proceso se &nbsp;podrá llevar a cabo &nbsp;o dar continuidad electrónicamente
                @else
                    Nota: (*****) &nbsp;La Dirección Comercial aprueba la vinculación de proveedores comerciales. La Dirección Administrativa aprueba la vinculación de proveedores administrativos. Si el proveedor es considerado PEP (Persona políticamente expuesta) será la Gerencia quien apruebe la vinculación previa verificación del oficial de cumplimiento. De acuerdo con el Decreto 830 de 2021, si han transcurrido más de dos (2) años desde la finalización de su cargo público, ya no será considerado Persona Políticamente Expuesta (PEP) para efectos de este formulario. No obstante, en caso de poseer una cuenta en el exterior, deberá informar el país, la entidad financiera y el tipo de cuenta. Este proceso se &nbsp;podrá llevar a cabo &nbsp;o dar continuidad electrónicamente.
                @endif
            </td>
        </tr>
    </table>
</body>
</html>

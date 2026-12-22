{{--
    PDF de una versión del formato de vinculación y actualización de clientes. Reproduce el formato vigente según el
    tipo de persona (CustomerVersion::form()):
      - Natural: doc/Clientes/FO-300-14 VINCULACIÓN_ACTUALIZACIÓN PERSONA NATURAL CLIENTE.xlsx (v15).
      - Jurídica: doc/Clientes/FO-300-36 VINCULACIÓN_ACTUALIZACIÓN PERSONA JURÍDICA CLIENTE.xlsx (v5).
    Los textos fijos se copian del formato. Variables: $version (CustomerVersion con CustomerVersionPdf::RELATIONS),
    $company (CompanySettings), $logo (data URI o null) y $sensitive (incluye información financiera y PEP).
--}}
@use('App\Enums\ResidenceZone')
@use('App\Enums\SignatureStep')
@use('Modules\Sales\App\Enums\CustomerApprover')
@use('Modules\Sales\App\Enums\CustomerChannel')
@use('Modules\Sales\App\Enums\CustomerContactRole')
@use('Modules\Sales\App\Enums\CustomerLinkedBy')
@use('Modules\Sales\App\Enums\CustomerRequestType')
@use('Modules\Sales\App\Models\CustomerDocument')
@use('Modules\Sales\App\Models\CustomerVersion')
@use('Modules\Sales\App\Support\CustomerDeclarations')
@php
    $form = CustomerVersion::form($version->person_type);
    $natural = $version->isNatural();
    $customer = $version->customer;

    $date = fn ($value) => $value?->format('d/m/Y') ?? '';
    $money = fn ($value) => $value === null ? '' : '$ '.number_format((float) $value, 0, ',', '.');
    // Casilla del formato: marcada (☒) o vacía (☐) con su texto.
    $box = fn (bool $checked, string $label = '') => '<span class="opt">'.($checked ? '&#9746;' : '&#9744;').'&nbsp;'.str_replace(' ', '&nbsp;', e($label)).'</span> ';
    $yesNo = fn (?bool $value) => $box($value === true, 'Si').$box($value === false, 'No');
    $dmy = fn ($value) => $value
        ? '<span class="dmy">'.$value->format('d').'</span><span class="dmy">'.$value->format('m').'</span><span class="dmy">'.$value->format('Y').'</span>'
        : '<span class="dmy ph">dd</span><span class="dmy ph">mm</span><span class="dmy ph">año</span>';
    $reserved = 'Información reservada (Ley 1581 de 2012): requiere permiso para ver datos sensibles.';
    $contact = fn (CustomerContactRole $role) => $version->contacts->firstWhere('role', $role);
    $groups = $version->protectionGroupsLabel();
    $documentTypes = $version->documents->pluck('type');

    $verifySignature = $version->signatureFor(SignatureStep::Verify);
    $complianceSignature = $version->signatureFor(SignatureStep::Compliance);
    $approvalSignature = $version->signatureFor(SignatureStep::CustomerApproval);
    $approver = $version->approver;
    // Observaciones de la aprobación: en un asociado se dejan el número y la fecha del acta (nota del formato).
    $approvalNotes = collect([
        $version->council_minutes_number ? 'Acta del Consejo de Administración N.º '.$version->council_minutes_number.' del '.$date($version->council_minutes_date) : null,
        $version->approval_in_system === false ? 'Firma física de Gerencia del '.$date($version->approval_signed_on) : null,
        $version->approval_observations,
    ])->filter()->join('. ');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $form['code'] }} {{ $version->identification }} v{{ $version->number }}</title>
    <style>
        @page { margin: 2.4cm 1.1cm 1cm 1.1cm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6pt; color: #000; }
        header { position: fixed; top: -2.15cm; left: 0; right: 0; height: 1.9cm; }
        header table { width: 100%; border-collapse: collapse; }
        header td { vertical-align: middle; }
        .logo { width: 22%; }
        .logo img { max-height: 1.6cm; max-width: 3.6cm; }
        .logo-text { font-size: 11pt; font-weight: bold; color: #0b7fc1; }
        .heading { width: 56%; text-align: center; font-weight: bold; font-size: 6.8pt; line-height: 1.35; }
        .code { width: 22%; text-align: right; font-size: 6.4pt; line-height: 1.35; }
        table.f { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .f td { border: 0.5pt solid #000; padding: 1px 3px; vertical-align: middle; word-wrap: break-word; }
        .bar { background: #000; color: #fff; font-weight: bold; text-align: left; }
        .bar-c { background: #000; color: #fff; font-weight: bold; text-align: center; }
        .l { background: #d9d9d9; font-weight: bold; font-size: 5.6pt; }
        .lc { background: #d9d9d9; font-weight: bold; font-size: 5.6pt; text-align: center; }
        .dark { background: #a6a6a6; font-weight: bold; }
        .note { font-size: 5.8pt; }
        .it { font-style: italic; }
        .c { text-align: center; }
        .row-l td { height: 11px; }
        .sign { height: 1.1cm; text-align: center; color: #555; }
        .obs { height: 1cm; vertical-align: top !important; }
        .opt { margin-right: 6px; }
        .dmy { display: inline-block; width: 30%; text-align: center; }
        .ph { color: #aaa; }
        .declaration { font-size: 5.6pt; padding: 2px 8px 3px 8px !important; }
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
                    CLIENTES<br>
                    {{ mb_strtoupper($company->legal_name) }}
                </td>
                <td class="code">
                    Código:{{ $form['code'] }}<br>
                    Versión:{{ $form['version'] }}<br>
                    Fecha de emisión:{{ $form['issued_on'] }}<br>
                    &nbsp;{{-- "Página: X de Y" lo escribe CustomerVersionPdf sobre el lienzo de DomPDF. --}}
                </td>
            </tr>
        </table>
    </header>

    <table class="f">
        <colgroup><col style="width: 16%"><col style="width: 17%"><col style="width: 16%"><col style="width: 17%"><col style="width: 16%"><col style="width: 18%"></colgroup>
        <tr>
            <td colspan="2" class="l">TIPO DE SOLICITUD</td>
            <td colspan="4">{!! $box($version->request_type === CustomerRequestType::Linkage, 'Vinculación') !!}{!! $box($version->request_type === CustomerRequestType::Update, 'Actualización de datos') !!}</td>
        </tr>
        <tr><td colspan="6" class="bar">1. INFORMACIÓN DEL CLIENTE</td></tr>
        @if ($natural)
            <tr class="row-l">
                <td class="l">Nombres y apellidos</td><td>{{ $version->name }}</td>
                <td class="l">Tipo de identificación</td><td>{{ $version->document_type->label() }}</td>
                <td class="l">Número de identificación</td><td>{{ $version->identification }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Nacionalidad (para CE o PAS)</td><td>{{ $version->nationality?->name }}</td>
                <td class="l">País de residencia</td><td>{{ $version->country?->name }}</td>
                <td class="l">Departamento de nacimiento</td><td>{{ $version->birthDepartment?->name }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Fecha de nacimiento</td><td>{!! $dmy($version->birth_date) !!}</td>
                <td class="l">Fecha de expedición</td><td>{!! $dmy($version->document_issued_on) !!}</td>
                <td class="l">Municipio de nacimiento</td><td>{{ $version->birthMunicipality?->name }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Nivel de educación</td><td>{{ $version->education_level }}</td>
                <td class="l">¿Pertenece a algún grupo de protección especial constitucional?</td>
                <td>{!! $yesNo($version->protection_groups === null ? null : $groups !== '') !!}</td>
                <td class="l">Grupo</td><td>{{ $groups }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Si aplica otro grupo de protección especial describa cuál</td><td>{{ $version->protection_group_other }}</td>
                <td class="l">Dirección de domicilio</td><td>{{ $version->address }}</td>
                <td class="l">Zona</td><td>{!! $box($version->residence_zone === ResidenceZone::Urban, 'Urbana') !!}{!! $box($version->residence_zone === ResidenceZone::Rural, 'Rural') !!}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Departamento de domicilio</td><td>{{ $version->department?->name }}</td>
                <td class="l">Municipio de domicilio</td><td>{{ $version->municipality?->name }}</td>
                <td class="l">Teléfono/ Celular</td><td>{{ $version->phone }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Correo electrónico</td><td>{{ $version->email }}</td>
                <td class="l">Ocupación</td><td>{{ $version->occupation }}</td>
                <td class="l">Otra ocupación, ¿Cuál?</td><td>{{ $version->occupation_other }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Empresa donde labora</td><td>{{ $version->employer_name }}</td>
                <td class="l">Actividad económica (para independientes)</td><td>{{ $version->independent_activity }}</td>
                <td class="l">CIIU, si aplica</td><td>{{ $version->economicActivity?->code }}</td>
            </tr>
            <tr><td colspan="6" class="lc">APLICA PARA MENORES DE EDAD</td></tr>
            <tr class="row-l">
                <td class="l">Nombre de representante legal o apoderado</td><td colspan="3">{{ $version->minor_representative_name }}</td>
                <td class="l">Número de identificación</td><td>{{ $version->minor_representative_identification }}</td>
            </tr>
        @else
            <tr class="row-l">
                <td class="l">Razón social</td><td>{{ $version->name }}</td>
                <td class="l">NIT</td><td>{{ $version->identification }}</td>
                <td class="l">País de constitución de la persona jurídica</td><td>{{ $version->country?->name }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Dirección de domicilio</td><td>{{ $version->address }}</td>
                <td class="l">Departamento de domicilio</td><td>{{ $version->department?->name }}</td>
                <td class="l">Municipio de domicilio</td><td>{{ $version->municipality?->name }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Correo electrónico</td><td>{{ $version->email }}</td>
                <td class="l">Teléfono/Celular</td><td>{{ $version->phone }}</td>
                <td class="l">CIIU</td><td>{{ $version->economicActivity?->code }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Actividad económica</td><td>{{ $version->economic_activity_description }}</td>
                <td class="l">Régimen tributario</td><td>{{ $version->tax_regime }}</td>
                <td class="l">Tipo de empresa</td><td>{{ $version->company_type }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">Nombre completo del representante legal</td><td>{{ $version->legal_representative_name }}</td>
                <td class="l">Tipo de identificación del representante legal</td><td>{{ $version->legal_representative_document_type?->label() }}</td>
                <td class="l">Número de identificación</td><td>{{ $version->legal_representative_identification }}</td>
            </tr>
            <tr><td colspan="6" class="lc">Información de propietarios, consorciados o accionistas (Personas jurídicas de derecho privado)</td></tr>
            <tr><td colspan="6" class="note">Diligenciar Nombre o razón social y N° de identificación de los accionistas, consorciados o propietarios que tengan una participación directa o indirecta mayor o igual al (5%) del capital social, aporte o participación.</td></tr>
            <tr>
                <td class="lc">Tipo de identificación</td><td class="lc">Número de identificación</td><td class="lc">Nombre completo/Razón social</td>
                <td class="lc">Representante Legal (RL)</td><td class="lc">No. Identificación del RL</td><td class="lc">Porcentaje de participación (%)</td>
            </tr>
            @foreach ($version->shareholders->pad(max(3, $version->shareholders->count()), null) as $shareholder)
                <tr class="row-l">
                    <td>{{ $shareholder?->document_type->value }}</td><td>{{ $shareholder?->identification }}</td><td>{{ $shareholder?->name }}</td>
                    <td>{{ $shareholder?->legal_representative_name }}</td><td>{{ $shareholder?->legal_representative_identification }}</td>
                    <td class="c">{{ $shareholder ? ($shareholder->ownership_percentage !== null ? number_format((float) $shareholder->ownership_percentage, 2, ',', '.').' %' : 'No informado') : '' }}</td>
                </tr>
            @endforeach
        @endif
    </table>

    <table class="f">
        <colgroup><col style="width: 34%"><col style="width: 16%"><col style="width: 34%"><col style="width: 16%"></colgroup>
        <tr><td colspan="4" class="bar">{{ $natural ? '2. DECLARACIÓN DE INGRESOS' : '2. INFORMACIÓN FINANCIERA ($)' }}</td></tr>
        @if ($sensitive)
            @if ($natural)
                <tr class="row-l">
                    <td class="l">Ingresos mensuales (*)</td><td>{{ $money($version->monthly_income) }}</td>
                    <td class="l">Valor de otros ingresos</td><td>{{ $money($version->other_income) }}</td>
                </tr>
                <tr class="row-l"><td class="l">¿Cuál actividad? (**)</td><td colspan="3">{{ $version->other_income_activity }}</td></tr>
            @else
                <tr class="row-l">
                    <td class="l">Ingresos mensuales derivados de su actividad principal</td><td>{{ $money($version->monthly_income) }}</td>
                    <td class="l">Otros ingresos no operacionales o derivados de otra actividad</td><td>{{ $money($version->other_income) }}</td>
                </tr>
                <tr class="row-l">
                    <td class="l">Total de activos</td><td>{{ $money($version->total_assets) }}</td>
                    <td class="l">Total de pasivos</td><td>{{ $money($version->total_liabilities) }}</td>
                </tr>
                <tr class="row-l"><td class="l">Total de patrimonio</td><td colspan="3">{{ $money($version->total_equity) }}</td></tr>
            @endif
            <tr class="row-l"><td class="l" colspan="2">¿La {{ $natural ? 'PN' : 'PJ' }} se encuentra actualmente en algún proceso de ley de insolvencia?</td><td colspan="2">{!! $yesNo($version->in_insolvency) !!}</td></tr>
            <tr class="row-l">
                <td class="l">¿Realiza operaciones en moneda extranjera?</td><td>{!! $yesNo($version->foreign_currency_operations) !!}</td>
                <td class="l">¿Cuáles?</td><td>{{ $version->foreign_currency_detail }}</td>
            </tr>
            <tr class="row-l">
                <td class="l">¿Posee cuentas en moneda extranjera?</td><td>{!! $yesNo($version->has_foreign_accounts) !!}</td>
                <td colspan="2">{{ $version->has_foreign_accounts ? collect([$version->foreignAccountCountry?->name, $version->foreign_account_bank, $version->foreign_account_type])->filter()->join(' · ') : '' }}</td>
            </tr>
            @if ($natural)
                <tr><td colspan="4" class="note">Nota: (*) Ingresos mensuales derivados de la actividad principal. (**) Especifique la actividad adicional de la cual obtiene los otros ingresos indicados.</td></tr>
            @endif
        @else
            <tr><td colspan="4" class="c it">{{ $reserved }}</td></tr>
        @endif
    </table>

    <table class="f">
        <colgroup><col style="width: 14%"><col style="width: 14%"><col style="width: 22%"><col style="width: 16%"><col style="width: 10%"><col style="width: 12%"><col style="width: 12%"></colgroup>
        <tr><td colspan="7" class="bar">{{ $natural ? '3. APLICA PARA PERSONAS POLÍTICAMENTE EXPUESTAS- PEP' : '3. CONTROL DE PERSONAS POLÍTICAMENTE EXPUESTAS- PEP' }}</td></tr>
        <tr><td colspan="7" class="note">{{ $natural ? 'Nota: ' : '' }}Diligencie el númeral 3 si alguna de las siguientes respuestas es afirmativa: desempeña o ha desempeñado cargos públicos relevantes, administra recursos públicos, o tiene relación familiar o de asociación con una Persona Políticamente Expuesta (PEP), conforme al Decreto 830 de 2021.</td></tr>
        @if ($sensitive)
            <tr class="row-l">
                <td class="l" colspan="2">¿Administra recursos públicos?</td><td>{!! $yesNo($version->manages_public_resources) !!}</td>
                <td class="l" colspan="2">¿Es una persona políticamente expuesta - PEP?</td><td colspan="2">{!! $yesNo($version->declares_pep) !!}</td>
            </tr>
            <tr class="row-l">
                <td class="l" colspan="2">Cargo público</td><td>{{ $version->public_office }}</td>
                <td class="l" colspan="2">¿Tiene relación* con PEP?</td><td colspan="2">{!! $yesNo($version->has_pep_relationship) !!}</td>
            </tr>
            <tr class="row-l">
                <td class="l" colspan="2">Fecha de inicio en el cargo PEP</td><td>{{ $date($version->pep_starts_on) }}</td>
                <td class="l" colspan="2">Fecha de finalización en el cargo PEP o si sigue vigente</td>
                <td colspan="2">{{ $version->public_office ? ($date($version->pep_ends_on) ?: 'Vigente') : '' }}</td>
            </tr>
            <tr><td colspan="7" class="note">Nota: Relacione su grupo básico familiar como PEP (Padres, esposo/esposa, Suegros, Hijos, Yerno/Nuera, Abuelos, Hermanos, Cuñados y Nietos)</td></tr>
            <tr>
                <td class="lc">Tipo de documento</td><td class="lc">Número de documento</td><td class="lc">Nombre y apellidos</td><td class="lc">Parentesco/Relación*</td>
                <td class="lc">Es PEP</td><td class="lc">Cargo del PEP</td><td class="lc">Fecha de finalización en el cargo PEP</td>
            </tr>
            @foreach ($version->pepRelatives->pad(max(3, $version->pepRelatives->count()), null) as $relative)
                <tr class="row-l">
                    <td>{{ $relative?->document_type->value }}</td><td>{{ $relative?->identification }}</td><td>{{ $relative?->name }}</td>
                    <td>{{ $relative?->relationship }}</td><td class="c">{{ $relative ? ($relative->is_pep ? 'Sí' : 'No') : '' }}</td>
                    <td>{{ $relative?->public_office }}</td><td>{{ $relative?->is_pep ? ($date($relative->pep_ends_on) ?: 'Vigente') : '' }}</td>
                </tr>
            @endforeach
        @else
            <tr><td colspan="7" class="c it">{{ $reserved }}</td></tr>
        @endif
    </table>

    <table class="f">
        <colgroup><col style="width: 16%"><col style="width: 26%"><col style="width: 18%"><col style="width: 24%"><col style="width: 16%"></colgroup>
        <tr><td colspan="5" class="bar">4. INFORMACIÓN RELACIONADA CON LOS PEDIDOS/ FACTURACIÓN ELECTRÓNICA{{ $natural ? '' : ' (En la casilla de Facturación, favor indicar los datos del responsable de recibir facturación eléctronica)' }}</td></tr>
        <tr><td class="lc"></td><td class="lc">Nombre de la persona</td><td class="lc">Cargo</td><td class="lc">Correo</td><td class="lc">Teléfono/celular</td></tr>
        @foreach ([CustomerContactRole::OrdersPrimary, CustomerContactRole::OrdersSecondary, CustomerContactRole::Billing] as $role)
            @php $person = $contact($role); @endphp
            <tr class="row-l">
                <td class="l">{{ $role === CustomerContactRole::Billing ? 'Facturación' : 'Pedidos' }}</td>
                <td>{{ $person?->name }}</td><td>{{ $person?->job_title }}</td><td>{{ $person?->email }}</td><td>{{ $person?->phone }}</td>
            </tr>
        @endforeach
        <tr class="row-l"><td class="l" colspan="2">Recepción de pedidos (detalle días y horarios en caso de que exista restricción en la recepción)</td><td colspan="3">{{ $version->orders_reception_schedule }}</td></tr>
    </table>

    <table class="f"><tr><td class="bar">5. DECLARACIONES Y AUTORIZACIONES</td></tr></table>
    {{-- Tabla aparte: con table-layout fixed, DomPDF toma los anchos de la primera fila (la del título los igualaba). --}}
    <table class="f">
        <colgroup><col style="width: 6%"><col style="width: 94%"></colgroup>
        @foreach (CustomerDeclarations::for($version->person_type) as $field => $declaration)
            <tr>
                <td class="c" style="width: 6%">{!! $box((bool) $version->{$field}) !!}</td>
                <td class="declaration" style="width: 94%">{{ $declaration['text'] }}</td>
            </tr>
        @endforeach
    </table>

    <table class="f">
        <colgroup><col style="width: 20%"><col style="width: 50%"><col style="width: 30%"></colgroup>
        <tr><td colspan="3" class="bar">6. EN CONSTANCIA DE COMPRENSIÓN Y CONFORMIDAD CON TODO LO ANTERIOR, SE FIRMA:</td></tr>
        {{-- Firma del cliente desde su enlace (fase 3): su sello y su fecha como fecha de diligenciamiento. --}}
        @php $customerSignature = $version->signatureFor(\App\Enums\SignatureStep::CustomerSignature); @endphp
        <tr><td class="l">Firma</td><td class="sign {{ $customerSignature ? 'sign-signed' : '' }}">@if ($customerSignature) @include('pdf.partials.signature-stamp', ['electronic' => $customerSignature]) @endif</td><td rowspan="2" class="c note">HUELLA<br>(Índice derecho)</td></tr>
        <tr class="row-l"><td class="l">Fecha de diligenciamiento</td><td>{!! $dmy($customerSignature?->signed_at ?? $version->submitted_at) !!}</td></tr>
        <tr><td colspan="3" class="note">Nota: Si este formato es diligenciado de manera digital, la huella se reemplaza y valida con la carga de la firma digital.</td></tr>
        <tr><td colspan="3" class="lc">DOCUMENTOS ANEXOS</td></tr>
        @php
            // Texto del formato => tipo de anexo sembrado (característica customer_document_type).
            $annexes = ['Fotocopia del documento de identificación' => 'Documento de identificación',
                'Certificado de existencia y representación legal con vigencia no mayor a 3 meses'.($natural ? ' (si aplica)' : '') => CustomerDocument::CHAMBER_OF_COMMERCE_TYPE,
                'Registro único tributario (RUT)' => 'Registro único tributario (RUT)'];
            if (! $natural) {
                $annexes['Acuerdo de creación de la entidad (solo aplica para entidades públicas)'] = 'Acuerdo de creación de la entidad';
            }
        @endphp
        @foreach ($annexes as $annex => $type)
            <tr class="row-l"><td colspan="3">{!! $box($documentTypes->contains($type)) !!} {{ $annex }}</td></tr>
        @endforeach
    </table>

    <table class="f">
        <colgroup><col style="width: 16%"><col style="width: 18%"><col style="width: 16%"><col style="width: 16%"><col style="width: 16%"><col style="width: 18%"></colgroup>
        <tr><td colspan="6" class="bar-c">ESPACIO RESERVADO PARA USO EXCLUSIVO DE LA {{ mb_strtoupper($company->legal_name) }}</td></tr>
        <tr class="row-l">
            <td class="l">Cliente vinculado por:</td>
            <td colspan="2">{!! $box($customer->linked_by === CustomerLinkedBy::Company, 'Empresa') !!}{!! $box($customer->linked_by === CustomerLinkedBy::Seller, 'Vendedor') !!}</td>
            <td class="l">Nombre de la persona que vincula:</td><td colspan="2">{{ $customer->linkerLabel() }}</td>
        </tr>
        <tr class="row-l">
            <td class="l">Listado de precio:</td><td>{{ $customer->price_list }}</td>
            <td class="l">Nivel de riesgo:</td><td>{{ $version->risk_level->label() }}{{ $version->is_pep ? ' (PEP)' : '' }}</td>
            <td class="l">Canal / Segmento comercial</td>
            <td>{{ collect([$customer->channel?->label(), $customer->commercial_segment])->filter()->join(' · ') }}</td>
        </tr>
        <tr><td colspan="6" class="note">Nota: Todos los clientes PEP serán considerados riego alto, las personas naturales no PEP riesgo medio y personas jurídicas no PEP riesgo bajo</td></tr>
    </table>

    <table class="f">
        <colgroup><col style="width: 7%"><col style="width: 26%"><col style="width: 7%"><col style="width: 26%"><col style="width: 7%"><col style="width: 27%"></colgroup>
        <tr><td colspan="6" class="bar-c">VERIFICACIÓN DE LA INFORMACIÓN / APROBACIÓN DE VINCULACIÓN-ACTUALIZACIÓN</td></tr>
        <tr>
            <td colspan="6" class="note">
                Nota: **** El funcionario que realice la gestión de la viculación/actualización será el encargado de firmar en el campo de responsable de la verificación<br>
                Nota: La firma de vinculación no será requerida para actualizaciones digitales. El campo correspondiente no se habilitará para este canal
            </td>
        </tr>
        <tr>
            <td colspan="2" class="dark">Firma responsable de la verificación (****)</td>
            <td colspan="2" class="dark">Firma verificación oficial de cumplimiento (*****) (si aplica)</td>
            <td colspan="2" class="dark">Firma responsable de aprobación de vinculación (*****){{ $approver ? ' · '.$approver->label() : '' }}</td>
        </tr>
        <tr>
            <td colspan="2" class="sign {{ $verifySignature ? 'sign-signed' : '' }}">
                @if ($verifySignature) @include('pdf.partials.signature-stamp', ['electronic' => $verifySignature]) @endif
            </td>
            <td colspan="2" class="sign {{ $complianceSignature ? 'sign-signed' : '' }}">
                @if ($complianceSignature)
                    @include('pdf.partials.signature-stamp', ['electronic' => $complianceSignature])
                @else
                    {{ $version->is_pep ? '' : 'No aplica' }}
                @endif
            </td>
            <td colspan="2" class="sign {{ $approvalSignature ? 'sign-signed' : '' }}">
                @if ($approvalSignature)
                    @include('pdf.partials.signature-stamp', ['electronic' => $approvalSignature, 'caption' => $approver === CustomerApprover::Council ? 'Por el Consejo de Administración' : null])
                @elseif ($version->approval_in_system === false)
                    Firma física de Gerencia registrada en el sistema
                @endif
            </td>
        </tr>
        <tr>
            <td class="dark">Nombre</td><td>{{ $version->verifier?->fullName() }}</td>
            <td class="dark">Nombre</td><td>{{ $version->complianceOfficer?->fullName() }}</td>
            <td class="dark">Nombre</td><td>{{ $version->approverUser?->fullName() }}</td>
        </tr>
        <tr>
            <td class="dark">Cargo</td><td>{{ $version->verified_position }}</td>
            <td class="dark">Cargo</td><td>{{ $version->compliance_position }}</td>
            <td class="dark">Cargo</td><td>{{ $version->approved_position }}</td>
        </tr>
        <tr>
            <td class="dark">Fecha</td><td>{{ $date($version->verified_at) }}</td>
            <td class="dark">Fecha</td><td>{{ $date($version->compliance_at) }}</td>
            <td class="dark">Fecha</td><td>{{ $date($version->approval_signed_on) }}</td>
        </tr>
        {{-- Línea propia del sistema (no está en el formato físico): fecha de consulta en listas restrictivas. --}}
        <tr>
            <td colspan="6">
                <strong>Consulta en listas restrictivas ({{ $natural ? 'persona natural' : 'representante legal y accionistas' }}):</strong>
                {{ $date($version->restrictive_lists_checked_on) }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="dark">Observaciones (Indicar los datos relevantes de la verificación)</td>
            <td colspan="2" class="dark">Observaciones</td>
            <td colspan="2" class="dark">Observaciones</td>
        </tr>
        <tr>
            <td colspan="2" class="obs">{{ $version->verification_observations }}</td>
            <td colspan="2" class="obs">{{ $version->compliance_observations }}</td>
            <td colspan="2" class="obs">{{ $approvalNotes }}</td>
        </tr>
        <tr>
            <td colspan="6" class="note it">
                Nota: (*****) La Dirección Comercial aprueba la vinculación de clientes no asociados y el Consejo de Administración la de clientes asociados. Si el cliente no asociado es considerado PEP (Persona políticamente expuesta) será la Gerencia quien apruebe la vinculación previa verificación del oficial de cumplimiento. Los clientes asociados serán PEP, por lo tanto serán aprobados por el Consejo de Administración previa verificación del oficial de cumplimiento; la Gerencia firma en su representación y en las observaciones se deja el número y la fecha del acta. De acuerdo con el Decreto 830 de 2021, si han transcurrido más de dos (2) años desde la finalización de su cargo público, ya no será considerado Persona Políticamente Expuesta (PEP) para efectos de este formulario. No obstante, en caso de poseer una cuenta en el exterior, deberá informar el país, la entidad financiera y el tipo de cuenta. Este proceso se podrá llevar a cabo o dar continuidad electrónicamente.
            </td>
        </tr>
    </table>
</body>
</html>

<?php

/*
 * Capturas de la guía de usuario: sección Proveedores (resources/guide/providers/*.md).
 *
 * Cada prueba siembra datos ficticios, recorre la pantalla como lo haría el usuario y guarda
 * las imágenes con guideShot(). Si una pantalla cambia y un selector deja de existir, la prueba
 * falla: es la señal para revisar el tema de la guía correspondiente.
 */

use App\Actions\Providers\ProviderFormInvitations;
use App\Actions\Providers\ProviderWorkflow;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\RiskLevel;
use App\Models\EconomicActivity;
use App\Models\ElectronicSignature;
use App\Models\GeographicLocation;
use App\Models\Process;
use App\Models\Provider;
use App\Models\ProviderFormInvitation;
use App\Models\ProviderLegacyUpdate;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Models\ServicePoint;
use App\Models\User;
use App\Settings\CompanySettings;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ProcessSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Administrative\App\Actions\ReevaluationWorkflow;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Modules\Administrative\App\Models\ReevaluationCriterion;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\Database\Seeders\PositionSeeder;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;

/**
 * Catálogos mínimos para los formularios: dos departamentos, sus municipios, Colombia y dos CIIU.
 *
 * @return array{department: GeographicLocation, municipality: GeographicLocation, country: GeographicLocation, activity: EconomicActivity}
 */
function providersGuideCatalogs(): array
{
    test()->seed([ProcessSeeder::class, CharacteristicOptionSeeder::class]);

    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $municipality = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
    GeographicLocation::factory()->city($department)->create(['code' => '23162', 'name' => 'Cereté']);
    $antioquia = GeographicLocation::factory()->department($colombia)->create(['code' => '05', 'name' => 'Antioquia']);
    GeographicLocation::factory()->city($antioquia)->create(['code' => '05001', 'name' => 'Medellín']);

    $activity = EconomicActivity::create(['code' => '4761', 'description' => 'Comercio al por menor de libros, periódicos, y materiales y artículos de papelería y escritorio']);
    EconomicActivity::create(['code' => '8121', 'description' => 'Limpieza general interior de edificios']);

    // Criterios de evaluación FO-400-37 (catálogo del formato): todo proveedor administrativo tiene uno.
    foreach ([
        ['good', 'Suministro de elementos y útiles de oficina, papelería y cafetería', 'low', 'Evaluación inicial y reevaluación o seguimiento a las órdenes de compra o prestación de servicio, según aplique'],
        ['good', 'Suministro de dotación', 'low', 'Seguimiento a contratos u órdenes de prestación de servicio, si aplica'],
        ['service', 'Fumigación', 'high', 'Evaluación inicial y reevaluación'],
        ['service', 'Litografía', 'medium', 'ANEXO 2. Encuesta de satisfacción de servicios prestados, FO-300-01, datos generales del proveedor'],
        ['service', 'Vigilancia', 'high', 'Evaluación inicial y reevaluación'],
    ] as [$type, $description, $impact, $followUp]) {
        EvaluationCriterion::create(['supply_type' => $type, 'description' => $description, 'impact' => $impact, 'follow_up' => $followUp, 'status' => 'active']);
    }

    return [
        'department' => $department,
        'municipality' => $municipality,
        'country' => $colombia,
        'activity' => $activity,
    ];
}

/**
 * Proveedor con su versión del FO-300-01 en el estado indicado y su vinculación al proceso.
 *
 * @param  array<string, mixed>  $provider  Atributos del tercero (nombre, identificación...).
 * @param  array<string, mixed>  $version  Atributos adicionales de la versión.
 */
function providersGuideWithForm(array $catalogs, array $provider, ProviderVersionStatus $status, ProviderScope $scope = ProviderScope::Administrative, array $version = []): ProviderLinkage
{
    $model = Provider::factory()->create([
        'email' => 'contacto@'.Str::slug($provider['name'], '').'.test',
        'phone' => '6047891234',
        'address' => 'Calle 27 # 4-15',
        'municipality_id' => $catalogs['municipality']->id,
        ...$provider,
    ]);

    $factory = ProviderVersion::factory()->status($status);
    $factory = $status === ProviderVersionStatus::Approved ? $factory->approved() : $factory;
    $factory->create([
        'provider_id' => $model->id,
        'email' => $model->email,
        'phone' => $model->phone,
        'address' => $model->address,
        'department_id' => $catalogs['department']->id,
        'municipality_id' => $catalogs['municipality']->id,
        'country_id' => $catalogs['country']->id,
        'economic_activity_id' => $catalogs['activity']->id,
        'economic_activity_description' => 'Venta de papelería y útiles de oficina',
        'monthly_income' => 45000000,
        'submitted_at' => $status === ProviderVersionStatus::Draft ? null : now()->subDays(2),
        ...($model->person_type === PersonType::Legal ? [
            'tax_regime' => 'Responsable de IVA',
            'company_type' => 'Privada',
            'legal_representative_name' => 'CAMILO ANDRÉS TORRES VEGA',
            'legal_representative_document_type' => IdentityDocumentType::CitizenshipCard,
            'legal_representative_identification' => '10777888',
            'total_assets' => 820000000,
            'total_liabilities' => 310000000,
            'total_equity' => 510000000,
        ] : []),
        ...$version,
    ]);

    return ProviderLinkage::factory()->scope($scope)->create([
        'provider_id' => $model->id,
        'evaluation_criterion_id' => EvaluationCriterion::requiredFor($scope) ? EvaluationCriterion::query()->orderBy('id')->value('id') : null,
        'status' => $status === ProviderVersionStatus::Approved ? ProviderLinkageStatus::Active : ProviderLinkageStatus::Pending,
        'approved_at' => $status === ProviderVersionStatus::Approved ? now() : null,
        'payment_condition' => 'Crédito',
        'payment_term' => '30 días',
    ]);
}

/** Proveedor básico (sin FO-300-01) con vinculación administrativa activa. */
function providersGuideBasic(array $catalogs, array $attributes): ProviderLinkage
{
    $provider = Provider::factory()->create([
        'risk_level' => null,
        'email' => 'ventas@'.Str::slug($attributes['name'], '').'.test',
        'phone' => '3104567890',
        'address' => 'Carrera 3 # 30-12',
        'municipality_id' => $catalogs['municipality']->id,
        'contact_name' => 'LAURA MÁRQUEZ',
        ...$attributes,
    ]);

    return ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create([
        'provider_id' => $provider->id,
        'evaluation_criterion_id' => EvaluationCriterion::query()->orderBy('id')->value('id'),
        'payment_condition' => 'Contado',
        'payment_term' => 'Contado',
    ]);
}

/**
 * Listado administrativo de ejemplo: un proveedor por cada situación del formato.
 *
 * @return array<string, ProviderLinkage>
 */
function providersGuideList(array $catalogs): array
{
    $lastYearEnd = now()->subYear()->endOfYear()->startOfDay();
    $rows = [
        'basic' => providersGuideBasic($catalogs, ['identification' => '901234567', 'name' => 'PAPELERÍA EL SINÚ S.A.S.']),
        // Formatos del año anterior: la regla anual permite abrir la actualización de este año.
        'current' => providersGuideWithForm($catalogs, ['identification' => '900456789', 'name' => 'CAFETERÍA Y SUMINISTROS LA RIBERA S.A.S.'], ProviderVersionStatus::Approved,
            version: ['created_at' => $lastYearEnd->subDays(25), 'approved_at' => $lastYearEnd->subDays(20)]),
        'draft' => providersGuideWithForm($catalogs, [
            'identification' => '1067888999', 'name' => 'JUAN CARLOS ÁLVAREZ MESA', 'person_type' => PersonType::Natural,
            'document_type' => IdentityDocumentType::CitizenshipCard, 'risk_level' => RiskLevel::Medium,
        ], ProviderVersionStatus::Draft),
        'expired' => providersGuideWithForm($catalogs, ['identification' => '900987654', 'name' => 'ASEO INTEGRAL DEL CARIBE S.A.S.'], ProviderVersionStatus::Approved,
            version: ['created_at' => now()->subYear()->subDays(30), 'approved_at' => now()->subYear()->subDays(20)]),
        'pep' => providersGuideWithForm($catalogs, ['identification' => '900321654', 'name' => 'SUMINISTROS DE OFICINA LA 41 S.A.S.', 'risk_level' => RiskLevel::High, 'is_pep' => true],
            ProviderVersionStatus::Verification, version: ['declares_pep' => true, 'public_office' => 'Concejal municipal', 'pep_starts_on' => '2024-01-01', 'is_pep' => true, 'risk_level' => RiskLevel::High]),
        'inactive' => providersGuideBasic($catalogs, ['identification' => '1065432100', 'name' => 'MIGUEL ÁNGEL PÉREZ ROMERO', 'person_type' => PersonType::Natural,
            'document_type' => IdentityDocumentType::CitizenshipCard]),
    ];

    // Vigente: vence un año después de su aprobación. Vencido: aprobado hace más de un año.
    $rows['current']->provider->update(['next_update_on' => $lastYearEnd->subDays(20)->addYear()->toDateString()]);
    $rows['expired']->provider->update(['next_update_on' => now()->subDays(20)->toDateString()]);
    $rows['inactive']->update(['status' => ProviderLinkageStatus::Inactive]);

    return $rows;
}

it('genera las capturas de los conceptos de proveedores', function (): void {
    $catalogs = providersGuideCatalogs();
    providersGuideList($catalogs);
    $this->actingAs(providersGuideAdmin());

    $page = visit('/administrative/providers')->resize(1440, 900);
    $page->assertSee('PAPELERÍA EL SINÚ S.A.S.');
    // Espera a que termine la animación de carga de la página.
    $page->wait(1.5);

    guideShot($page, 'providers-overview/01-administrative-list', [
        ['table thead th:nth-child(5)', '1'],
        ['table thead th:nth-child(6)', '2'],
        ['table thead th:nth-child(7)', '3'],
        ['table thead th:nth-child(9)', '4'],
    ], '.card');
});

/** Administrador con nombre ficticio legible (aparece en firmas, anexos y la barra superior). */
function providersGuideAdmin(): User
{
    $admin = actingAsAdmin();
    $admin->update(['name' => 'LUIS FERNANDO', 'lastname' => 'GÓMEZ ARIAS']);

    return $admin;
}

/** Abre la pantalla con el tamaño indicado (los modales grandes se capturan con más alto). */
function providersGuideVisit(string $url, int $width = 1440, int $height = 900): object
{
    return visit($url)->resize($width, $height);
}

/** Ejecuta un clic por selector CSS desde el navegador (botones de solo ícono). */
function providersGuideClick(object $page, string $selector, float $wait = 1): void
{
    $page->script('document.querySelector('.json_encode($selector).').click()');
    $page->wait($wait);
}

/** Desplaza el cuerpo del modal abierto hasta el elemento indicado. */
function providersGuideScrollTo(object $page, string $selector): void
{
    $page->script('document.querySelector('.json_encode($selector).').scrollIntoView({ block: "start" })');
    $page->wait(0.5);
}

it('genera las capturas del proveedor básico', function (): void {
    $catalogs = providersGuideCatalogs();
    $rows = providersGuideList($catalogs);
    // Proveedor que solo existe en Compras: al digitar su identificación se ofrece vincularlo.
    providersGuideWithForm($catalogs, ['identification' => '890111222', 'name' => 'DISTRIBUIDORA FARMACÉUTICA DEL NORTE S.A.S.'],
        ProviderVersionStatus::Approved, ProviderScope::Commercial);
    $this->actingAs(providersGuideAdmin());

    // 1. Botón Agregar del listado.
    $page = providersGuideVisit('/administrative/providers');
    $page->assertSee('PAPELERÍA EL SINÚ S.A.S.');
    guideShot($page, 'providers-basic/01-add-button', [['button[aria-label="Agregar"]', '1']]);

    // 2. Modal vacío: identificación primero y acceso al registro con FO-300-01.
    $page = providersGuideVisit('/administrative/providers', 1440, 1500);
    providersGuideClick($page, 'button[aria-label="Agregar"]');
    $page->assertSee('Registrar proveedor');
    guideShot($page, 'providers-basic/02-empty-modal', [
        ['#basic-person-type', '1'],
        ['#basic-document-type', '2'],
        ['#basic-identification', '3'],
        ['.app-modal.show .alert-info button', '4'],
    ], '.app-modal.show .modal-content');

    // 3. Identificación ya registrada en otro proceso.
    $page->type('#basic-identification', '890111222');
    $page->keys('#basic-identification', ['Tab']);
    $page->wait(1)->assertSee('DISTRIBUIDORA FARMACÉUTICA DEL NORTE S.A.S.');
    guideShot($page, 'providers-basic/03-existing-provider', [
        ['.app-modal.show .alert-warning', '1'],
        ['.app-modal.show .alert-warning button', '2'],
    ], '.app-modal.show .modal-content');

    // 4. Formulario diligenciado.
    $page = providersGuideVisit('/administrative/providers', 1440, 1500);
    providersGuideClick($page, 'button[aria-label="Agregar"]');
    $page->type('#basic-identification', '901777333');
    $page->keys('#basic-identification', ['Tab']);
    $page->type('#basic-name', 'TINTAS Y PAPELES DEL SINÚ S.A.S.');
    $page->type('#basic-contact', 'ANDREA LÓPEZ');
    chooseSearchable($page, '#basic-department', $catalogs['department']->name);
    chooseSearchable($page, '#basic-municipality', $catalogs['municipality']->name);
    $page->type('#basic-address', 'Calle 31 # 2-45, local 3');
    $page->type('#basic-phone', '3157778899');
    $page->type('#basic-email', 'ventas@tintasdelsinu.test');
    chooseSearchable($page, '#basic-criterion', 'Suministro de elementos y útiles de oficina, papelería y cafetería (Bien · impacto Bajo)');
    $page->select('#basic-payment-condition', 'Crédito');
    $page->select('#basic-payment-term', '30 días');
    $page->wait(0.5);
    guideShot($page, 'providers-basic/04-filled-form', [
        ['#basic-name', '1'],
        ['#basic-criterion', '2'],
        ['#basic-department', '3'],
        ['#basic-payment-condition', '4'],
        ['.app-modal.show .app-modal-submit', '5'],
    ], '.app-modal.show .modal-content');

    // 5. Editar: seleccionar la fila y usar el lápiz.
    $checkbox = 'tr[wire\\:key="provider-linkage-'.$rows['basic']->id.'"] input[type="checkbox"]';
    $page = providersGuideVisit('/administrative/providers');
    providersGuideClick($page, $checkbox);
    guideShot($page, 'providers-basic/05-edit-selected', [
        [$checkbox, '1'],
        ['button[aria-label="Editar seleccionado"]', '2'],
        ['button[aria-label="Ver detalle"]', '3'],
    ], '.card');

    // 6. Detalle del proveedor básico.
    $page = providersGuideVisit('/administrative/providers/'.$rows['basic']->id, 1440, 1000);
    $page->assertSee('Diligenciar FO-300-01');
    guideShot($page, 'providers-basic/06-basic-detail', [
        ['button[wire\\:click="openTerms"]', '1'],
        ['.document-header button[wire\\:click^="$dispatch"]', '2'],
        ['.document-header button.btn-primary', '3'],
        ['.alert-info', '4'],
    ]);

    // 7. Confirmación al diligenciar el FO-300-01.
    providersGuideClick($page, '.document-header button.btn-primary');
    $page->assertSee('Se abrirá el FO-300-01 en Borrador');
    guideShot($page, 'providers-basic/07-start-form-confirm', [], '.swal2-popup');

    // 8. Proveedor básico con formatos de años anteriores (cargados del sistema anterior): sigue sin FO-300-01.
    $historical = providersGuideBasic($catalogs, ['identification' => '900135792', 'name' => 'PAPELES Y CARTONES DEL CARIBE S.A.S.']);
    ProviderVersion::factory()->status(ProviderVersionStatus::Approved)->create([
        'provider_id' => $historical->provider_id, 'created_at' => now()->subYear()->startOfYear()->addMonths(2),
        'approved_at' => now()->subYear()->startOfYear()->addMonths(2)->addDays(5), 'municipality_id' => $catalogs['municipality']->id,
        'risk_level' => RiskLevel::Low, 'email' => $historical->provider->email, 'phone' => $historical->provider->phone,
        'address' => $historical->provider->address,
    ]);
    $page = providersGuideVisit('/administrative/providers/'.$historical->id, 1440, 1000);
    $page->assertSee('no está vigente');
    guideShot($page, 'providers-basic/08-historical-years', [
        ['.document-header button[wire\:click^="$dispatch"]', '1'],
        ['.document-header button.btn-primary', '2'],
        ['.provider-years-card', '3'],
        ['.alert-info:has(.bi-eye)', '4'],
    ]);
});

it('genera las capturas del select con buscador y del grupo de protección múltiple', function (): void {
    $catalogs = providersGuideCatalogs();
    $colombia = $catalogs['country'];
    foreach (['08' => 'Atlántico', '13' => 'Bolívar', '70' => 'Sucre', '25' => 'Cundinamarca'] as $code => $name) {
        GeographicLocation::factory()->department($colombia)->create(['code' => $code, 'name' => $name]);
    }
    $admin = providersGuideAdmin();
    $linkage = providersGuideWithForm($catalogs, ['identification' => '1067123456', 'name' => 'MARÍA FERNANDA LÓPEZ DÍAZ',
        'person_type' => PersonType::Natural, 'document_type' => IdentityDocumentType::CitizenshipCard], ProviderVersionStatus::Draft,
        version: ['birth_date' => '1985-04-12', 'document_issued_on' => '2003-05-20', 'education_level' => 'Universitario (pregrado)',
            'occupation' => 'Independiente', 'residence_zone' => 'urban', 'protection_groups' => ['Mujer cabeza de familia']]);
    $this->actingAs($admin);

    $page = providersGuideVisit('/administrative/providers/'.$linkage->id, 1440, 1500);
    providersGuideClick($page, 'button[wire\\:click="editDraft"]', 1.5);
    $page->assertSee('Editar proveedor (FO-300-01)');

    // Select con buscador: se abre la lista y se filtra al escribir (sin tildes ni mayúsculas).
    providersGuideClick($page, '#provider-department', 0.5);
    $page->type('.searchable-select-menu.show input[type="search"]', 'cor')->wait(0.4);
    guideShot($page, 'standard-lists/08-searchable-select', [
        ['#provider-department', '1'],
        ['.searchable-select-menu.show .searchable-select-search', '2'],
        ['.searchable-select-menu.show .dropdown-item.active', '3'],
    ], '.app-modal.show .modal-content');
    $page->script("document.querySelector('.searchable-select-menu.show input[type=\"search\"]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))");
    $page->wait(0.3);

    // Grupo de protección: selección múltiple con etiquetas que se pueden quitar.
    providersGuideScrollTo($page, '#provider-protection-groups');
    providersGuideClick($page, '#provider-protection-groups', 0.5);
    $page->script("[...document.querySelectorAll('.searchable-select-menu.show .dropdown-item')].find((item) => item.textContent.includes('Población afrocolombiana')).click()");
    $page->wait(0.8);
    guideShot($page, 'providers-form/11-protection-groups', [
        ['#provider-protection-groups', '1'],
        ['.searchable-select-menu.show .dropdown-item.is-selected', '2'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas del diligenciamiento del FO-300-01', function (): void {
    $catalogs = providersGuideCatalogs();
    $admin = providersGuideAdmin();
    $linkage = providersGuideWithForm($catalogs, ['identification' => '901555666', 'name' => 'ASEO Y DOTACIONES DEL SINÚ S.A.S.'],
        ProviderVersionStatus::Draft);
    $version = $linkage->provider->versions()->firstOrFail();
    $version->contacts()->create(['role' => ProviderContactRole::SalesRepresentative, 'name' => 'DIANA PATRICIA OSORIO', 'job_title' => 'ASESORA COMERCIAL', 'phone' => '3008765432', 'email' => 'dosorio@aseosinu.test']);
    $version->shareholders()->create(['document_type' => IdentityDocumentType::CitizenshipCard, 'identification' => '10777888',
        'name' => 'CAMILO ANDRÉS TORRES VEGA', 'ownership_percentage' => 60]);
    $version->documents()->create(['type' => 'Registro único tributario (RUT)', 'path' => 'providers/guide/rut.pdf',
        'original_name' => 'RUT ASEO Y DOTACIONES.pdf', 'uploaded_by' => $admin->id]);
    $this->actingAs($admin);
    $url = '/administrative/providers/'.$linkage->id;

    // 1. Detalle del Borrador: Editar borrador.
    $page = providersGuideVisit($url);
    $page->assertSee('Editar borrador');
    guideShot($page, 'providers-form/01-draft-detail', [
        ['button[wire\\:click="editDraft"]', '1'],
        ['.card-header .badge.bg-secondary', '2'],
    ]);

    // 2. Modal del formato: primeras secciones.
    $page = providersGuideVisit($url, 1440, 1500);
    providersGuideClick($page, 'button[wire\\:click="editDraft"]', 1.5);
    $page->assertSee('Editar proveedor (FO-300-01)');
    guideShot($page, 'providers-form/02-form-top', [
        ['#provider-person-type', '1'],
        ['#provider-identification', '2'],
        ['#provider-department', '3'],
    ], '.app-modal.show .modal-content');

    // 3. Actividad económica, información financiera y PEP.
    providersGuideScrollTo($page, '#form-economic_activity_id');
    guideShot($page, 'providers-form/03-form-financial-pep', [
        ['#form-economic_activity_id', '1'],
        ['#provider-monthly-income', '2'],
        ['#provider-public-resources', '3'],
        ['#provider-declares-pep', '3'],
        ['#provider-pep-relationship', '3'],
    ], '.app-modal.show .modal-content');

    // "Tiene relación con un PEP": aparecen los datos de esa persona PEP (luego se desmarca).
    providersGuideClick($page, '#provider-pep-relationship', 1.2);
    providersGuideScrollTo($page, '#provider-declares-pep');
    guideShot($page, 'providers-form/10-pep-relationship', [
        ['#provider-pep-relationship', '1'],
        ['#provider-pep-relation-name', '2'],
        ['#provider-pep-relation-id', '2'],
        ['#provider-pep-relation-relationship', '2'],
        ['#provider-pep-relation-office', '3'],
        ['#provider-pep-relation-starts', '3'],
        ['#provider-pep-relation-ends', '3'],
    ], '.app-modal.show .modal-content');
    providersGuideClick($page, '#provider-pep-relationship', 1.2);

    // 4. Contactos y declaraciones obligatorias.
    providersGuideScrollTo($page, '#provider-contact-sales_manager-name');
    guideShot($page, 'providers-form/04-form-contacts-declarations', [
        ['#provider-contact-sales_representative-name', '1'],
        ['#provider-contact-sales_representative-job-title', '1'],
        ['#provider-truthfulness', '2'],
        ['#provider-data-processing', '2'],
        ['#provider-information-received', '2'],
        ['#provider-funds-origin', '2'],
        ['.app-modal.show .app-modal-submit', '3'],
    ], '.app-modal.show .modal-content');

    // Campo en pesos: se ve con formato colombiano y Livewire guarda el número sin formato.
    $page->type('#provider-other-income', '1234567,5');
    expect($page->script("document.querySelector('#provider-other-income').value"))->toBe('1.234.567,5');
    $page->type('#provider-other-income-activity', 'Arriendos');
    providersGuideClick($page, '.app-modal.show .app-modal-submit', 2);
    expect((float) $version->fresh()->other_income)->toBe(1234567.5);

    // 5. Accionistas, familiares PEP y anexos en el detalle.
    $page = providersGuideVisit($url, 1440, 1000);

    // Texto completo de una declaración al pasar el mouse (o enfocar) su ícono.
    $page->script("document.querySelector('.provider-declaration:nth-child(4) .provider-declaration-info').focus()");
    $page->wait(0.8);
    guideShot($page, 'providers-form/09-declaration-detail', [
        ['.provider-declaration:nth-child(4) .provider-declaration-info', '1'],
    ], '.card:has(.provider-declaration) .card-body');
    $page->script('document.activeElement.blur()');
    $page->wait(0.3);
    // Accionista con NIT: aparecen el representante legal y su cédula.
    $page->select('#shareholder-type', 'NIT');
    $page->wait(1);
    guideShot($page, 'providers-form/05-shareholders', [
        ['#shareholder-type', '1'],
        ['#shareholder-pct', '2'],
        ['#shareholder-rep', '3'],
        ['#shareholder-rep-id', '3'],
        ['form[wire\\:submit="addShareholder"] button[type="submit"]', '4'],
    ], '.document-lines:has(#shareholder-pct)');

    guideShot($page, 'providers-form/06-pep-relatives', [
        ['#relative-type', '1'],
        ['#relative-id', '1'],
        ['#relative-name', '1'],
        ['#relative-relationship', '1'],
        ['form[wire\\:submit="addRelative"] button[type="submit"]', '2'],
    ], '.document-lines:has(#relative-name)');

    $page->select('#document-type', ProviderVersionDocument::CHAMBER_OF_COMMERCE_TYPE);
    $page->wait(1);
    guideShot($page, 'providers-form/07-documents', [
        ['#document-type', '1'],
        ['#document-issued', '2'],
        ['#document-file', '3'],
        ['form[wire\\:submit="addDocument"] button[type="submit"]', '4'],
    ], '.document-lines:has(#document-file)');

    // 6. Enviar a verificación.
    guideShot($page, 'providers-form/08-submit', [
        ['.card:has(.bi-pen) .list-group', '1'],
        ['.card:has(.bi-pen) button.btn-primary', '2'],
    ], '.card:has(.bi-pen)');
});

it('genera las capturas de la verificación y aprobación', function (): void {
    $catalogs = providersGuideCatalogs();
    $admin = providersGuideAdmin();
    $other = User::factory()->create(['name' => 'SANDRA MILENA', 'lastname' => 'RÍOS CANO']);
    test()->seed(PositionSeeder::class);
    $other->update(['position_id' => HrCharacteristicOption::where('name', 'Auxiliar Administrativo')->value('id')]);
    $admin->update(['position_id' => HrCharacteristicOption::where('name', 'Director Administrativo')->value('id')]);
    $signed = ['submitted_position' => 'Auxiliar Administrativo', 'verified_position' => 'Auxiliar Administrativo'];

    $inVerification = providersGuideWithForm($catalogs, ['identification' => '900222333', 'name' => 'PAPELERÍA Y TINTAS DEL CARIBE S.A.S.'],
        ProviderVersionStatus::Verification, version: ['submitted_by' => $other->id]);

    $inCompliance = providersGuideWithForm($catalogs, ['identification' => '900321654', 'name' => 'SUMINISTROS DE OFICINA LA 41 S.A.S.', 'risk_level' => RiskLevel::High, 'is_pep' => true],
        ProviderVersionStatus::Compliance, version: ['declares_pep' => true, 'public_office' => 'Concejal municipal', 'pep_starts_on' => '2024-01-01',
            'is_pep' => true, 'risk_level' => RiskLevel::High, 'submitted_by' => $other->id, 'verified_by' => $other->id, 'verified_at' => now()->subDay(), ...$signed]);

    $inApproval = providersGuideWithForm($catalogs, ['identification' => '900444555', 'name' => 'COMERCIALIZADORA DE INSUMOS MONTERÍA S.A.S.'],
        ProviderVersionStatus::Approval, version: ['submitted_by' => $other->id, 'verified_by' => $other->id, 'verified_at' => now()->subDay(),
            'verification_observations' => 'RUT y cámara de comercio verificados.', ...$signed]);
    ProviderLinkage::factory()->scope(ProviderScope::Commercial)->create(['provider_id' => $inApproval->provider_id]);

    $rejected = providersGuideWithForm($catalogs, ['identification' => '900888777', 'name' => 'IMPRESOS LA PLAZA S.A.S.'],
        ProviderVersionStatus::Rejected, version: ['submitted_by' => $other->id, 'rejected_by' => $other->id, 'rejected_at' => now()->subDay(),
            'rejection_reason' => 'El certificado de cámara de comercio tiene más de tres meses.']);
    $rejected->update(['status' => ProviderLinkageStatus::Rejected]);

    // El administrador es director de Administrativo y oficial de cumplimiento en estas capturas.
    Process::where('name', 'Administrativo')->update(['director_id' => $admin->id]);
    $settings = app(CompanySettings::class);
    $settings->compliance_officer_id = $admin->id;
    $settings->save();
    $this->actingAs($admin);

    // 1. Verificación.
    $page = providersGuideVisit('/administrative/providers/'.$inVerification->id, 1440, 1000);
    $page->assertSee('Verificar');
    guideShot($page, 'providers-review/01-verify', [
        ['#review-notes', '1'],
        ['#restrictive-lists-checked-on', '2'],
        ['#provider-verify', '3'],
        ['.card:has(.bi-pen) button.btn-outline-danger', '4'],
        ['.card:has(.bi-pen) button.btn-outline-secondary', '5'],
    ], '.card:has(.bi-pen)');

    // 1a. Modal de firma electrónica: se pide la contraseña sin salir de la pantalla.
    $page->type('#review-notes', 'RUT y cámara de comercio verificados.');
    $page->script("const input = document.querySelector('#restrictive-lists-checked-on'); input.value = '".now()->toDateString()."'; input.dispatchEvent(new Event('input', { bubbles: true }));");
    providersGuideClick($page, '#provider-verify');
    $page->assertSee('Firmar electrónicamente');
    $page->type('#signature-password', 'password');
    guideShot($page, 'providers-review/13-signature-modal', [
        ['.app-modal.show .signature-summary', '1'],
        ['#signature-password', '2'],
        ['.app-modal.show .app-modal-submit', '3'],
    ], '.app-modal.show .modal-content');

    // 1b. Consulta de una firma por su código (firma hecha sobre otro proveedor de la captura).
    $signedVersion = providersGuideWithForm($catalogs, ['identification' => '900135790', 'name' => 'TONER Y SUMINISTROS DEL VALLE S.A.S.'],
        ProviderVersionStatus::Verification, version: ['submitted_by' => $other->id])->provider->versions()->firstOrFail();
    app(ProviderWorkflow::class)->verify($signedVersion, $admin->refresh(), null, now()->toDateString());
    $code = ElectronicSignature::query()->latest('id')->value('verification_code');

    $page = providersGuideVisit('/signatures/verify?code='.$code, 1440, 900);
    $page->assertSee('Firma válida');
    guideShot($page, 'providers-review/14-verify-signature', [
        ['#signature-code', '1'],
        ['#signature-result .alert-success', '2'],
        ['#signature-result .signature-summary', '3'],
    ], '.card');

    // 1c. Firma física de Gerencia de un PEP ya aprobado por el director.
    $pep = providersGuideWithForm($catalogs, ['identification' => '900765432', 'name' => 'DOTACIONES Y UNIFORMES DEL SINÚ S.A.S.', 'risk_level' => RiskLevel::High, 'is_pep' => true],
        ProviderVersionStatus::Approval, version: ['declares_pep' => true, 'public_office' => 'Edil', 'pep_starts_on' => '2024-01-01',
            'is_pep' => true, 'risk_level' => RiskLevel::High, 'submitted_by' => $other->id, 'verified_by' => $other->id, 'verified_at' => now()->subDays(3),
            'compliance_by' => $admin->id, 'compliance_at' => now()->subDays(2), 'compliance_position' => 'Director Administrativo',
            'compliance_observations' => 'Sin reportes en listas restrictivas.', ...$signed]);
    app(ProviderWorkflow::class)->approve($pep->provider->versions()->firstOrFail(), $admin->refresh(), 'Aprobado.');

    $page = providersGuideVisit('/administrative/providers/'.$pep->id, 1440, 1000);
    $page->assertSee('Registrar firma de Gerencia');
    guideShot($page, 'providers-review/11-management', [
        ['.card:has(.bi-pen) .list-group-item:nth-child(2)', '1'],
        ['.card:has(.bi-pen) .list-group-item:nth-child(4)', '2'],
        ['.card:has(.bi-pen) .list-group-item:nth-child(5)', '3'],
        ['button[wire\:click="openManagementApproval"]', '4'],
    ], '.card:has(.bi-pen)');

    providersGuideClick($page, 'button[wire\:click="openManagementApproval"]');
    guideShot($page, 'providers-review/12-management-form', [
        ['#management-signed-on', '1'], ['#management-notes', '2'],
    ], '.app-modal.show .modal-content');

    // 2. Oficial de cumplimiento (PEP).
    $page = providersGuideVisit('/administrative/providers/'.$inCompliance->id, 1440, 1000);
    $page->assertSee('Visto bueno de cumplimiento');
    guideShot($page, 'providers-review/02-compliance', [
        ['.card:has(.bi-pen) .list-group-item:nth-child(3)', '1'],
        ['button[wire\\:click="openSignature(\'certifyCompliance\')"]', '2'],
    ], '.card:has(.bi-pen)');

    // 3. Aprobación por proceso.
    $page = providersGuideVisit('/administrative/providers/'.$inApproval->id, 1440, 1000);
    $page->assertSee('pendiente (director de Comercial)');
    guideShot($page, 'providers-review/03-approve', [
        ['.card:has(.bi-pen) .list-group-item:nth-child(3)', '1'],
        ['.card:has(.bi-pen) .list-group-item:nth-child(4)', '2'],
        ['button[wire\\:click="openSignature(\'approve\')"]', '3'],
    ], '.card:has(.bi-pen)');

    // 4. Rechazo: confirmación y resultado.
    $page = providersGuideVisit('/administrative/providers/'.$inVerification->id, 1440, 1000);
    $page->type('#review-notes', 'El RUT anexo no corresponde al proveedor.');
    providersGuideClick($page, '.card:has(.bi-pen) button.btn-outline-danger');
    $page->assertSee('Las vinculaciones pendientes quedarán rechazadas.');
    guideShot($page, 'providers-review/04-reject-confirm', [], '.swal2-popup');

    $page = providersGuideVisit('/administrative/providers/'.$rejected->id, 1440, 1000);
    $page->assertSee('Corregir FO-300-01');
    guideShot($page, 'providers-review/05-rejected', [
        ['.document-header .badge.bg-danger', '1'],
        ['.card-body > .alert-danger', '2'],
        ['.document-header button:has(.bi-pencil)', '3'],
    ]);

    // 5. Corregir el rechazado: la misma versión vuelve a Borrador con el motivo a la vista.
    providersGuideClick($page, '.document-header button:has(.bi-pencil)');
    providersGuideClick($page, '.swal2-confirm', 1.5);
    $page->assertSee('Corrección de un rechazo');
    guideShot($page, 'providers-review/06-correction', [
        ['.card-header .badge.bg-secondary', '1'],
        ['.card-body > .alert-warning', '2'],
        ['.document-header .badge', '3'],
    ]);

    // 6. Otro proceso se vincula en el mismo año del formato aprobado: firma sobre la versión vigente.
    $sameYear = providersGuideWithForm($catalogs, ['identification' => '900777444', 'name' => 'DOTACIONES HOSPITALARIAS DEL SINÚ S.A.S.'],
        ProviderVersionStatus::Approved, version: ['submitted_by' => $other->id, 'verified_by' => $other->id, 'verified_at' => now()->subDay()]);
    $commercial = ProviderLinkage::factory()->scope(ProviderScope::Commercial)->create(['provider_id' => $sameYear->provider_id]);
    Process::where('name', 'Comercial')->update(['director_id' => $admin->id]);

    $page = providersGuideVisit('/shopping/providers/'.$commercial->id, 1440, 1000);
    $page->assertSee('pendiente (director de Comercial)');
    guideShot($page, 'providers-review/07-same-year-linkage', [
        ['.card:has(.bi-pen) .card-body .list-group-item.text-body-secondary', '1'],
        ['button[wire\\:click="openSignature(\'approve\')"]', '2'],
    ], '.card:has(.bi-pen)');

    // 7. PDF y años del formato: dos versiones y una actualización del sistema anterior.
    $provider = Provider::factory()->create(['identification' => '900666111', 'name' => 'ÚTILES Y OFICINA DEL CARIBE S.A.S.', 'municipality_id' => $catalogs['municipality']->id,
        'email' => 'ventas@utilesdelcaribe.test', 'phone' => '6047812233', 'address' => 'Avenida Primera # 40-10']);
    ProviderLegacyUpdate::create(['provider_id' => $provider->id, 'year' => now()->year - 2, 'updated_on' => now()->subYears(2)->subMonth()->toDateString()]);
    ProviderVersion::factory()->approved()->create(['provider_id' => $provider->id, 'created_at' => now()->subYear()->subDays(10),
        'municipality_id' => $catalogs['municipality']->id, 'address' => $provider->address, 'email' => $provider->email])->update(['approved_at' => now()->subYear()]);
    ProviderVersion::factory()->approved()->create(['provider_id' => $provider->id, 'number' => 2, 'request_type' => ProviderRequestType::Update,
        'municipality_id' => $catalogs['municipality']->id, 'address' => $provider->address, 'email' => $provider->email]);
    $history = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->create(['provider_id' => $provider->id, 'payment_condition' => 'Crédito', 'payment_term' => '30 días']);

    $page = providersGuideVisit('/administrative/providers/'.$history->id, 1440, 1000);
    guideShot($page, 'providers-review/08-pdf-button', [
        ['.document-header button[wire\\:click^="downloadPdf"]', '1'],
        ['.document-header button:has(.bi-calendar3)', '2'],
    ]);

    providersGuideClick($page, '.document-header button:has(.bi-calendar3)', 0.8);
    $page->assertSee('Años del FO-300-01');
    guideShot($page, 'providers-review/09-years', [
        ['.provider-year.active', '1'],
        ['button.provider-year:not(.active)', '2'],
        ['.provider-year-legacy', '3'],
    ], '.provider-years-card');

    providersGuideClick($page, 'button.provider-year:not(.active)', 1.5);
    $page->assertSee('solo lectura');
    guideShot($page, 'providers-review/10-older-year', [
        ['.provider-year.active', '1'],
        ['.alert-info:has(.bi-eye)', '2'],
        ['.alert-info:has(.bi-eye) button', '3'],
        ['.document-header button[wire\\:click^="downloadPdf"]', '4'],
    ]);
});

it('genera las capturas de la actualización anual, vinculación y estado', function (): void {
    $catalogs = providersGuideCatalogs();
    $rows = providersGuideList($catalogs);
    $this->actingAs(providersGuideAdmin());

    // 1. Proveedor vigente: Actualizar FO-300-01.
    $page = providersGuideVisit('/administrative/providers/'.$rows['current']->id, 1440, 1000);
    $page->assertSee('Actualizar FO-300-01');
    guideShot($page, 'providers-maintenance/01-update-button', [
        ['.document-header .document-section:nth-child(3)', '1'],
        ['.document-header button.btn-primary', '2'],
    ]);

    providersGuideClick($page, '.document-header button.btn-primary');
    $page->assertSee('copiada de la vigente');
    guideShot($page, 'providers-maintenance/02-update-confirm', [], '.swal2-popup');

    // 2. Formato vencido.
    $page = providersGuideVisit('/administrative/providers/'.$rows['expired']->id, 1440, 1000);
    $page->assertSee('Vencida: no se pueden hacer órdenes');
    guideShot($page, 'providers-maintenance/03-expired', [
        ['.document-header .document-section:nth-child(3)', '1'],
    ], '.document-header');

    // 3. Vincular desde Compras un proveedor administrativo.
    $page = providersGuideVisit('/shopping/providers', 1440, 1500);
    providersGuideClick($page, 'button[aria-label="Agregar"]', 1.5);
    $page->type('#provider-identification', '900456789');
    $page->keys('#provider-identification', ['Tab']);
    $page->wait(1)->assertSee('Vincular a mi proceso');
    guideShot($page, 'providers-maintenance/04-link-other-process', [
        ['#provider-identification', '1'],
        ['.app-modal.show .alert-warning button', '2'],
    ], '.app-modal.show .modal-content');

    // 4. Activar o inactivar (pantalla ancha: el botón está a la vista).
    $checkbox = 'tr[wire\\:key="provider-linkage-'.$rows['inactive']->id.'"] input[type="checkbox"]';
    $page = providersGuideVisit('/administrative/providers', 1700, 900);
    providersGuideClick($page, $checkbox);
    guideShot($page, 'providers-maintenance/05-toggle', [
        [$checkbox, '1'],
        ['.table-actions-wide button[aria-label="Activar / inactivar seleccionados"]', '2'],
    ], '.card');

    // 5. Condiciones del proceso.
    $page = providersGuideVisit('/administrative/providers/'.$rows['current']->id, 1440, 1000);
    providersGuideClick($page, 'button[wire\\:click="openTerms"]');
    $page->assertSee('Condiciones del proceso');
    guideShot($page, 'providers-maintenance/06-terms', [
        ['#terms-criterion', '1'],
        ['#terms-condition', '2'],
        ['#terms-term', '3'],
    ], '.app-modal.show .modal-content');

});

it('genera la captura de los datos reservados', function (): void {
    $rows = providersGuideList(providersGuideCatalogs());

    // Quien solo consulta (sin "process") no ve la información financiera ni la PEP.
    $this->actingAs(userWith('administrative-providers-read'));
    $page = providersGuideVisit('/administrative/providers/'.$rows['current']->id, 1440, 1000);
    $page->assertSee('Datos reservados');
    guideShot($page, 'providers-maintenance/07-sensitive-hidden', [
        ['.document-section:has(.bi-lock)', '1'],
    ], '.card:not(.document-header):has(> .card-body > .document-sections)');
});

it('genera las capturas de los criterios de evaluación', function (): void {
    $catalogs = providersGuideCatalogs();
    providersGuideList($catalogs);
    $this->actingAs(providersGuideAdmin());

    // 1. Listado del FO-400-37 con impacto, seguimiento y proveedores que lo usan.
    $page = providersGuideVisit('/administrative/provider-evaluation/criteria', 1440, 900);
    $page->assertSee('Fumigación')->wait(1);
    guideShot($page, 'providers-evaluation-criteria/01-list', [
        ['button[aria-label="Agregar"]', '1'],
        ['table thead th:nth-child(4)', '2'],
        ['table thead th:nth-child(5)', '3'],
        ['table thead th:nth-child(6)', '4'],
    ], '.card');

    // 2. Modal de un criterio.
    $page = providersGuideVisit('/administrative/provider-evaluation/criteria', 1440, 1200);
    providersGuideClick($page, 'button[aria-label="Agregar"]');
    $page->assertSee('Agregar criterio');
    $page->select('#criterion-supply-type', 'Servicio');
    $page->type('#criterion-description', 'Mantenimiento de aires acondicionados');
    $page->select('#criterion-impact', 'Alto (2)');
    chooseSearchable($page, '#criterion-follow-up', 'Evaluación inicial y reevaluación');
    $page->wait(0.5);
    guideShot($page, 'providers-evaluation-criteria/02-form', [
        ['#criterion-supply-type', '1'],
        ['#criterion-description', '2'],
        ['#criterion-impact', '3'],
        ['#criterion-follow-up', '4'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de la reevaluación de proveedores', function (): void {
    $catalogs = providersGuideCatalogs();
    $this->actingAs(providersGuideAdmin());

    // Criterios del formato FO-400-38 v4.
    foreach ([
        ['Tiempo de entrega del producto', 'Entrega en el tiempo pactado', 25, 'Mayor al tiempo pactado', 'Igual al tiempo pactado', 'Menor al tiempo pactado'],
        ['Precio', 'Sostenimiento del precio ofrecido', 25, 'Incumplimiento del precio pactado', 'Cumplimiento del precio pactado', 'Mejora del precio pactado'],
        ['Condiciones de pago', 'Cumplimiento de las condiciones de pago pactadas', 5, 'Incumplimiento', 'Cumplimiento', 'Mejora'],
        ['Calidad del producto', 'Dentro de los requisitos exigidos', 25, 'Devolución por no calidad', 'Dentro de los requisitos exigidos', 'Supera los requisitos exigidos'],
        ['Garantía', 'Garantía, valor agregado y servicio posventa', 10, 'Incumplimiento de la garantía', 'Cumplimiento de la garantía', 'Mejora de la garantía'],
        ['Cumplimiento de los requisitos legales del SG-SST', 'Normatividad de SST según la naturaleza del negocio', 10, 'No cumple', 'Cumple parcialmente', 'Cumple satisfactoriamente'],
    ] as $index => [$name, $description, $weight, $low, $mid, $high]) {
        ReevaluationCriterion::create(['sort_order' => $index + 1, 'name' => $name, 'description' => $description, 'weight' => $weight,
            'low_label' => $low, 'low_value' => 1, 'mid_label' => $mid, 'mid_value' => 4, 'high_label' => $high, 'high_value' => 5, 'status' => 'active']);
    }

    // Proveedores de impacto alto: uno ya reevaluado el año pasado y dos pendientes de este año.
    $high = EvaluationCriterion::where('description', 'Fumigación')->sole();
    $vigilance = EvaluationCriterion::where('description', 'Vigilancia')->sole();
    $fumigation = providersGuideBasic($catalogs, ['identification' => '900246810', 'name' => 'FUMIGACIONES DEL SINÚ S.A.S.']);
    $fumigation->update(['evaluation_criterion_id' => $high->id]);
    $security = providersGuideBasic($catalogs, ['identification' => '900135246', 'name' => 'SEGURIDAD CÓRDOBA LTDA.']);
    $security->update(['evaluation_criterion_id' => $vigilance->id]);

    $workflow = app(ReevaluationWorkflow::class);
    $previous = $workflow->create($security, now()->subYear()->month(7)->day(15)->toDateString());
    foreach ($previous->items()->get()->values() as $position => $item) {
        $workflow->score($previous, $item->id, [4, 4, 5, 4, 4, 3][$position]);
    }
    $workflow->finalize($previous, auth()->user());

    // 1. Criterios de reevaluación.
    $page = providersGuideVisit('/administrative/provider-evaluation/reevaluation-criteria', 1440, 900);
    $page->assertSee('Calidad del producto')->wait(1);
    guideShot($page, 'providers-reevaluations/01-criteria', [
        ['#reevaluation-weight-total', '1'],
        ['button[aria-label="Agregar"]', '2'],
        ['table thead th:nth-child(5)', '3'],
    ], '.card');

    // 2. Listado con los pendientes del año.
    $page = providersGuideVisit('/administrative/provider-evaluation/reevaluations', 1440, 900);
    $page->assertSee('SEGURIDAD CÓRDOBA LTDA.')->wait(1);
    providersGuideClick($page, '#reevaluations-pending button', 0.6);
    guideShot($page, 'providers-reevaluations/02-list', [
        ['#reevaluations-pending', '1'],
        ['button[aria-label="Agregar"]', '2'],
        ['table thead th:nth-child(6)', '3'],
    ], '.card');

    // 3. Calificación en Borrador.
    $draft = $workflow->create($fumigation, now()->toDateString());
    $items = $draft->items()->get()->values();
    foreach ([4, 4, 4, 3] as $position => $scale) {
        $workflow->score($draft, $items[$position]->id, $scale);
    }
    $workflow->updateHeader($draft, ['evaluated_on' => now()->toDateString(), 'supply_description' => 'Fumigación de sedes',
        'conditions' => null, 'observations' => 'Cumple la frecuencia pactada; el informe de la última visita llegó con retraso.']);
    $page = providersGuideVisit('/administrative/provider-evaluation/reevaluations/'.$draft->id, 1440, 1400);
    $page->assertSee('Criterios para la calificación de desempeño');
    providersGuideClick($page, '#reevaluation-item-'.$items[4]->id.'-4', 0.8);
    providersGuideClick($page, '#reevaluation-item-'.$items[5]->id.'-3', 0.8);
    guideShot($page, 'providers-reevaluations/03-scoring', [
        ['#reevaluation-item-'.$items[5]->id.'-3', '1'],
        ['#reevaluation-items thead th:nth-child(5)', '2'],
        ['#reevaluation-score', '3'],
        ['#reevaluation-edit-header', '4'],
        ['#reevaluation-document-form', '5'],
    ]);

    // 4. Finalizada.
    $workflow->finalize($draft->fresh(), auth()->user());
    $page = providersGuideVisit('/administrative/provider-evaluation/reevaluations/'.$draft->id, 1440, 900);
    $page->assertSee('Finalizada');
    guideShot($page, 'providers-reevaluations/04-finalized', [
        ['#reevaluation-result', '1'],
        ['#reevaluation-reopen', '2'],
        ['#reevaluation-pdf', '3'],
    ], '.document-header');
});

it('genera las capturas del enlace del proveedor para la actualización anual', function (): void {
    $catalogs = providersGuideCatalogs();
    $admin = providersGuideAdmin();

    // Formato vigente del año anterior: este año aún no tiene solicitud (regla anual).
    $this->travelTo(now()->subYear());
    $linkage = providersGuideWithForm($catalogs, ['identification' => '901234567', 'name' => 'DISTRIBUIDORA PAPELERA DEL SINÚ S.A.S.'], ProviderVersionStatus::Approved);
    $this->travelBack();
    $linkage->provider->currentVersion->contacts()->create(['role' => ProviderContactRole::SalesRepresentative, 'name' => 'MARÍA JOSÉ RUIZ',
        'job_title' => 'Asesora comercial', 'phone' => '3104445566', 'email' => 'ventas@papeleradelsinu.test']);
    $this->actingAs($admin);

    // 1. Botón en la ficha.
    $page = providersGuideVisit('/administrative/providers/'.$linkage->id);
    $page->assertSee('Enviar enlace al proveedor');
    $page->wait(1.5);
    guideShot($page, 'providers-portal/01-invite-button', [['#provider-invite', '1']], '.document-header');

    // 2. Ventana con el correo propuesto.
    providersGuideClick($page, '#provider-invite');
    guideShot($page, 'providers-portal/02-invite-modal', [
        ['#invitation-email', '2'],
        ['.app-modal.show .app-modal-submit', '3'],
    ], '.app-modal.show .modal-content');

    // 3. Estado del enlace enviado.
    providersGuideClick($page, '.app-modal.show .app-modal-submit', 2);
    $page->assertSee('Enviado al proveedor');
    providersGuideScrollTo($page, '#provider-invitation');
    guideShot($page, 'providers-portal/03-invitation-status', [
        ['#provider-invitation strong', '1'],
        ['#provider-invitation-revoke', '2'],
    ], '#provider-invitation');

    // 4. Página pública: el token se conoce solo en el correo; para la captura se crea un enlace con token fijo.
    $draft = $linkage->provider->openVersion()->firstOrFail();
    $draft->update(['monthly_income' => null]);
    $token = Str::random(64);
    $invitation = ProviderFormInvitation::factory()->withToken($token)->create([
        'provider_version_id' => $draft->id, 'provider_linkage_id' => $linkage->id, 'email' => 'ventas@papeleradelsinu.test', 'sent_by' => $admin->id,
    ]);

    $page = providersGuideVisit('/providers/form-update/'.$token);
    $page->assertSee('Enviarme el código');
    providersGuideClick($page, '#portal-request-code', 1.5);
    // El código real llega al correo: la captura fija uno conocido.
    $invitation->update(['code_hash' => Hash::make('482913'), 'code_expires_at' => now()->addMinutes(10), 'code_attempts' => 0]);
    $page->type('#portal-code-input', '482913');
    guideShot($page, 'providers-portal/04-portal-code', [
        ['#portal-code-input', '2'],
        ['#portal-confirm-code', '2'],
    ], '#portal-code');

    // 5. Formulario del proveedor (sección financiera, que debe diligenciar).
    providersGuideClick($page, '#portal-confirm-code', 2);
    $page->assertSee('Firmar y enviar');
    providersGuideScrollTo($page, '#provider-monthly-income');
    guideShot($page, 'providers-portal/05-portal-form', [
        ['#provider-monthly-income', '3'],
        ['#portal-save', '5'],
        ['#portal-sign', '6'],
    ]);

    // 6. Firma con el código.
    $draft->update(['monthly_income' => 45000000, 'total_assets' => 820000000, 'total_liabilities' => 310000000, 'total_equity' => 510000000]);
    $page = providersGuideVisit('/providers/form-update/'.$token);
    $page->assertSee('Firmar y enviar');
    providersGuideClick($page, '#portal-sign', 2.5);
    $page->assertSee('Firmar el FO-300-01');
    guideShot($page, 'providers-portal/06-portal-sign', [
        ['#portal-signer', '7'],
        ['#portal-signature-code', '7'],
    ], '.app-modal.show .modal-content');

    // 7. Firma del proveedor en la ficha (se firma con el flujo real).
    $invitation->update(['code_hash' => Hash::make('135790'), 'code_expires_at' => now()->addMinutes(10), 'code_attempts' => 0]);
    app(ProviderFormInvitations::class)->sign($invitation->fresh(), '135790');

    $page = providersGuideVisit('/administrative/providers/'.$linkage->id, 1440, 1000);
    $page->assertSee('Diligenciado y firmado por el proveedor');
    providersGuideScrollTo($page, '#provider-signature');
    guideShot($page, 'providers-portal/07-provider-signature', [
        ['#provider-signature', '1'],
    ], '.card:has(#provider-signature)');
});

it('genera las capturas de los reportes de proveedores y de los indicadores por proceso', function (): void {
    $catalogs = providersGuideCatalogs();
    $rows = providersGuideList($catalogs);
    $admin = providersGuideAdmin();

    // Datos ficticios para el reporte PEP: una empresa relacionada con un PEP y una persona natural con un familiar PEP.
    $rows['current']->provider->currentVersion->update(['has_pep_relationship' => true, 'pep_relation_name' => 'ROBERTO ANDRÉS LÓPEZ DÍAZ',
        'pep_relation_identification' => '78111222', 'pep_relation_office' => 'Diputado departamental', 'pep_relation_relationship' => 'Socio',
        'pep_relation_starts_on' => '2024-01-01']);
    $rows['current']->provider->currentVersion->contacts()->create(['role' => ProviderContactRole::SalesRepresentative, 'name' => 'MARÍA JOSÉ RUIZ',
        'job_title' => 'Asesora comercial', 'phone' => '3104445566', 'email' => 'ventas@laribera.test']);
    $rows['draft']->provider->openVersion->pepRelatives()->create(['document_type' => 'CC', 'identification' => '26111333', 'name' => 'LUZ MARINA ÁLVAREZ MESA',
        'relationship' => 'Hermano(a)', 'is_pep' => true, 'public_office' => 'Alcaldesa municipal']);
    // Vigente que vence en 40 días: aparece en Por renovar (60 días) y en el gráfico de vencimientos.
    $rows['current']->provider->update(['next_update_on' => now()->addDays(40)->toDateString()]);
    $settings = app(CompanySettings::class);
    $settings->compliance_officer_id = $admin->id;
    $settings->save();
    $this->actingAs($admin);

    // 1. Información completa: se ocultan columnas para que el contacto quepa en la captura.
    $page = providersGuideVisit('/reports/administrative/providers', 1600, 900);
    $page->assertSee('CAFETERÍA Y SUMINISTROS LA RIBERA S.A.S.');
    $page->wait(1);
    $page->script("const report = Livewire.all().find((component) => component.name === 'administrative::pages.administrative-provider-report');"
        ."['person_type', 'legal_representative', 'form_year', 'approved_on', 'pep', 'criterion', 'impact', 'payment_term', 'department', 'municipality', 'address', 'phone', 'email', 'legal_representative_identification', 'economic_activity', 'tax_regime', 'company_type', 'contact_sales_manager']"
        .'.forEach((column) => report.$wire.toggleColumn(column));');
    $page->wait(1.5);
    $page->script("document.querySelector('.table-actions-group').style.gap = '16px'; document.querySelector('.table-actions-group').style.display = 'flex'");
    guideShot($page, 'reports-providers/01-report', [
        ['#data-table-page thead tr:nth-child(2)', '1'],
        ['#data-table-page tbody tr:first-child td:nth-child(2) a', '2'],
        ['#data-table-page thead th:nth-child(26)', '3'],
        ['#provider-report-export', '4'],
        ['[aria-label="Configurar columnas"]', '5'],
    ], '#page_layout .card');

    // 2. Terceros PEP.
    $page = providersGuideVisit('/reports/providers/pep', 1600, 900);
    $page->assertSee('ROBERTO ANDRÉS LÓPEZ DÍAZ');
    $page->wait(1);
    $page->script("const report = Livewire.all().find((component) => component.name === 'pages::provider-pep-report');"
        ."['person_identification', 'starts_on', 'ends_on', 'pep_type', 'provider_identification', 'person_type', 'processes', 'form', 'risk'].forEach((column) => report.\$wire.toggleColumn(column));");
    $page->wait(1.5);
    $page->script("document.querySelector('.table-actions-group').style.gap = '16px'; document.querySelector('.table-actions-group').style.display = 'flex'");
    guideShot($page, 'reports-provider-pep/01-report', [
        ['#pep-report-types', '1'],
        ['#data-table-page thead tr:nth-child(2)', '2'],
        ['#data-table-page thead th:nth-child(8)', '3'],
        ['#data-table-page thead th:nth-child(16)', '4'],
        ['#pep-report-export', '5'],
    ], '#page_layout .card');

    // 3. Indicadores por proceso (menú Home): Administrativo (proveedores) y Farmacia con datos ficticios.
    $page = providersGuideVisit('/indicators/administrative', 1600, 1250);
    $page->assertSee('Indicadores · Administrativo');
    $page->wait(2);
    guideShot($page, 'start-indicators/01-administrative', [
        ['#indicators-period', '1'],
        ['#kpi-administrative-renewed', '2'],
        ['#chart-administrative-expirations', '3'],
        ['#chart-administrative-form-status', '4'],
        ['[href*="/reports/administrative/providers"].dashboard-kpi', '5'],
    ]);
    $page->script("window.scrollTo(0, document.querySelector('#list-administrative-expiring').getBoundingClientRect().top + window.scrollY - 90)");
    $page->wait(0.5);
    guideShot($page, 'start-indicators/02-action-lists', [
        ['#list-administrative-expiring', '1'],
        ['#list-administrative-expiring tbody tr:first-child a', '2'],
        ['#list-administrative-pep', '3'],
    ]);

    $headquarters = ServicePoint::factory()->create(['name' => 'FARMACIA CENTRO', 'abbreviation' => 'CEN']);
    $north = ServicePoint::factory()->create(['name' => 'FARMACIA NORTE', 'abbreviation' => 'NOR']);
    foreach ([[$headquarters, 4, 20], [$north, 2, 9]] as [$point, $count, $days]) {
        $pending = Pending::factory()->finished()->create(['destination_id' => $point->id]);
        PendingItem::factory()->count($count)->for($pending)->create(['destination_code' => $point->code, 'status' => PendingItemStatus::Pending,
            'generic_name' => 'ACETAMINOFÉN 500 MG TABLETA', 'quantity' => 30, 'created_at' => now()->subDays($days)]);
        PendingItem::factory()->for($pending)->create(['destination_code' => $point->code, 'status' => PendingItemStatus::Fulfilled, 'quantity' => 10,
            'send_quantity' => 10, 'date_send' => now()->toDateString(), 'number_day' => 3]);
    }
    $page = providersGuideVisit('/indicators/pharmacy', 1600, 1250);
    $page->assertSee('Indicadores · Farmacia');
    $page->wait(2);
    guideShot($page, 'start-indicators/03-pharmacy', [
        ['#kpi-items-to-send', '1'],
        ['#kpi-items-days', '2'],
        ['#chart-pharmacy-to-send', '3'],
        ['#list-pharmacy-oldest', '4'],
    ]);
});

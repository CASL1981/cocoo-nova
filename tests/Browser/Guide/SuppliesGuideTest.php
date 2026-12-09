<?php

/*
 * Capturas de la guía de usuario: sección Suministros (resources/guide/supplies/*.md).
 * Usa artículos y proveedores ficticios; las fotos son imágenes de prueba.
 */

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ServicePointType;
use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ServicePoint;
use App\Models\User;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Storage;
use Modules\Administrative\App\Actions\GeneratePeriods;
use Modules\Administrative\App\Actions\GeneratePurchaseOrders;
use Modules\Administrative\App\Actions\ManageRequisitionLines;
use Modules\Administrative\App\Actions\PurchaseOrderWorkflow;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\App\Models\Requisition;

/** Lanza un evento de Livewire (abre los modales igual que sus botones) y espera la respuesta. */
function supplyGuideDispatch(object $page, string $event, array $params = [], float $seconds = 1): void
{
    $page->script('Livewire.dispatch('.json_encode($event).', '.json_encode((object) $params).')');
    $page->wait($seconds);
}

/** Separa los botones unidos de la barra de acciones para que cada recuadro numerado quede sobre su botón. */
function supplyGuideSpreadToolbar(object $page): void
{
    $page->wait(1);
    $page->script("document.querySelectorAll('.table-actions-group').forEach((group) => { group.style.display = 'flex'; group.style.gap = '16px'; });"
        ."document.querySelectorAll('.table-toolbar').forEach((bar) => bar.style.paddingTop = '18px');");
}

/** Proveedor ficticio con vinculación administrativa activa. */
function supplyGuideProvider(string $name, string $nit): Provider
{
    $provider = Provider::factory()->create(['name' => $name, 'identification' => $nit]);
    ProviderLinkage::factory()->create(['provider_id' => $provider->id, 'scope' => ProviderScope::Administrative, 'status' => ProviderLinkageStatus::Active]);

    return $provider;
}

it('genera las capturas de los artículos', function (): void {
    $this->actingAs(actingAsAdmin());
    $this->seed(CharacteristicSeeder::class);

    $units = Characteristic::where('code', Article::UNIT_CHARACTERISTIC_CODE)->firstOrFail();
    foreach (['UNIDAD', 'CAJA X 20', 'PAQUETE X 100', '500 GRAMOS', 'GALÓN X 4 LITROS'] as $unit) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $units->id, 'name' => $unit], ['status' => Status::Active]);
    }

    $papers = supplyGuideProvider('PAPELERÍA EJEMPLO S.A.S.', '900111222');
    $own = supplyGuideProvider('DISTRIBUIDORA FARMACÉUTICA EJEMPLO S.A.S.', '900123456');

    // Fotos de prueba: un cuadro de color por artículo (las imágenes falsas de Laravel salen negras).
    $colors = [[255, 213, 79], [66, 66, 66], [144, 202, 249], [236, 239, 241], [121, 85, 72], [129, 199, 132]];
    $photo = function (int $index) use ($colors): string {
        $image = imagecreatetruecolor(120, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$colors[$index]));
        ob_start();
        imagepng($image);
        $path = Article::IMAGE_DIRECTORY."/guide-{$index}.png";
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    };

    $articles = [
        ['RESALTADOR AMARILLO', 'FABER', 'Papelería', 'UNIDAD', $papers, false],
        ['LAPICERO NEGRO', 'PAPER MATE', 'Papelería', 'UNIDAD', $papers, false],
        ['GANCHOS LEGAJADORES', 'TRITON', 'Papelería', 'CAJA X 20', $papers, false],
        ['VASOS DESECHABLES 7 OZ', null, 'Cafetería', 'PAQUETE X 100', $own, true],
        ['CAFÉ EN POLVO', 'CAFÉ CÓRDOBA', 'Cafetería', '500 GRAMOS', $papers, false],
        ['JABÓN LÍQUIDO PARA MANOS', null, 'Aseo', 'GALÓN X 4 LITROS', $own, true],
    ];

    foreach ($articles as $index => [$name, $brand, $category, $unit, $provider, $stocked]) {
        Article::factory()->create([
            'code' => sprintf('ART-%04d', $index + 1), 'name' => $name, 'brand' => $brand, 'category' => $category, 'unit' => $unit,
            'preferred_provider_id' => $provider->id, 'is_stocked' => $stocked, 'image_path' => $photo($index),
        ]);
    }
    Article::factory()->create(['code' => 'ART-0007', 'name' => 'PAPEL CARBÓN', 'preferred_provider_id' => $papers->id, 'status' => Status::Inactive]);
    Article::factory()->create(['code' => 'ART-0008', 'name' => 'CINTA PARA MÁQUINA DE ESCRIBIR', 'preferred_provider_id' => $papers->id])->delete();

    $page = visit('/administrative/articles')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-articles/01-list', [
        ['[aria-label="Agregar"]', '1'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(3)', '2'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(5)', '3'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(7)', '4'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(8)', '5'],
        ['#data-table-page tbody tr.table-warning', '6'],
    ], '#page_layout .card');

    supplyGuideDispatch($page, 'open-article-create');
    $page->type('#article-name', 'Marcador borrable azul');
    $page->type('#article-max-quantity', '4');

    guideShot($page, 'supplies-articles/02-form', [
        ['.app-modal.show #article-name', '1'], ['.app-modal.show #article-category', '2'], ['.app-modal.show #article-unit', '3'],
        ['.app-modal.show #article-max-quantity', '4'], ['.app-modal.show #article-provider', '5'],
        ['.app-modal.show #article-is-stocked', '6'], ['.app-modal.show #article-image', '7'],
    ], '.app-modal.show .modal-content');

    Storage::disk('public')->delete(Article::query()->withTrashed()->whereNotNull('image_path')->pluck('image_path')->all());
});

it('genera las capturas del kardex', function (): void {
    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos']);
    $this->actingAs($admin);

    $own = supplyGuideProvider('DISTRIBUIDORA FARMACÉUTICA EJEMPLO S.A.S.', '900123456');
    $receiver = User::factory()->create(['name' => 'Carolina', 'lastname' => 'Pérez Ruiz', 'identification' => '1067000111']);
    $register = app(RegisterKardexMovement::class);
    $start = CarbonImmutable::today()->subMonths(3)->startOfMonth();

    $stock = [
        ['CINTA TRANSPARENTE ANCHA', 'UNIDAD', 159, 20],
        ['VASOS DESECHABLES 7 OZ', 'PAQUETE X 100', 40, 10],
        ['AZÚCAR BLANCA', '500 GRAMOS', 8, 10],
        ['SERVILLETAS', 'PAQUETE X 100', 25, null],
        ['JABÓN LÍQUIDO PARA MANOS', 'GALÓN X 4 LITROS', 0, 2],
    ];

    foreach ($stock as $index => [$name, $unit, $opening, $minimum]) {
        $article = Article::factory()->create([
            'code' => sprintf('ART-%04d', $index + 20), 'name' => $name, 'unit' => $unit, 'is_stocked' => true,
            'min_stock' => $minimum, 'preferred_provider_id' => $own->id,
        ]);
        $register->execute($article, KardexMovementType::Opening, $opening, $start, 'Conteo inicial');
    }

    $tape = Article::where('name', 'CINTA TRANSPARENTE ANCHA')->firstOrFail();
    $register->execute($tape, KardexMovementType::Exit, 47, $start->addDays(4), 'Pedido de papelería de enero', $receiver->id);
    $register->execute($tape, KardexMovementType::Exit, 61, $start->addDays(33), 'Pedido de papelería de marzo', $receiver->id);
    $register->execute($tape, KardexMovementType::Entry, 72, $start->addDays(55), 'Ingresan bolsas y empaques');
    $register->execute($tape, KardexMovementType::Adjustment, -3, $start->addDays(56), 'Conteo físico');
    // La anulación queda con fecha de hoy: va al final para respetar el orden cronológico.
    $wrong = $register->execute($tape, KardexMovementType::Entry, 27, $start->addDays(60), 'Ingreso con cantidad errada');
    $register->void($wrong);
    $register->execute($tape, KardexMovementType::Entry, 25, CarbonImmutable::today(), 'Ingreso corregido');

    $page = visit('/administrative/kardex')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-kardex/01-list', [
        ['#data-table-page tbody tr:first-child td:nth-child(3) a', '1'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(5)', '2'],
        ['#data-table-page thead tr:first-child th:nth-child(6)', '3'],
        ['[aria-label="Importar desde Excel / CSV"]', '4'],
    ], '#page_layout .card');

    $page = visit('/administrative/kardex/'.$tape->id)->resize(1600, 900);
    $page->wait(1);

    guideShot($page, 'supplies-kardex/02-detail', [
        ['.document-section', '1'],
        ['#kardex-entry', '2'],
        ['.document-lines-table tbody tr:first-child td:nth-child(5)', '3'],
        ['.document-lines-table tbody tr:first-child [aria-label="Anular movimiento"]', '4'],
    ], '#page_layout');

    $page->script("document.querySelector('#kardex-exit').click()");
    $page->wait(1);
    $page->type('#kardex-quantity', '12');
    $page->type('#kardex-observations', 'Pedido de papelería de septiembre');
    $page->script("document.querySelector('#kardex-received-by').closest('.position-relative').querySelector('.dropdown-item').click()");
    $page->wait(1);

    guideShot($page, 'supplies-kardex/03-exit', [
        ['.app-modal.show #kardex-moved-on', '1'], ['.app-modal.show #kardex-quantity', '2'],
        ['.app-modal.show #kardex-received-by', '3'], ['.app-modal.show #kardex-observations', '4'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de las listas de precios', function (): void {
    $this->actingAs(actingAsAdmin());
    $this->seed(CharacteristicOptionSeeder::class);

    $papers = supplyGuideProvider('PAPELERÍA EJEMPLO S.A.S.', '900111222');
    $cleaning = supplyGuideProvider('ASEO INSTITUCIONAL EJEMPLO S.A.S.', '900333444');

    $catalog = [
        ['RESALTADOR AMARILLO', 'UNIDAD', 1450, 19, 'FABER'],
        ['LAPICERO NEGRO', 'UNIDAD', 980, 19, 'PAPER MATE'],
        ['GANCHOS LEGAJADORES', 'CAJA X 20', 6200, 19, 'TRITON'],
        ['CUADERNO CUADRICULADO 100 HOJAS', 'UNIDAD', 4300, 0, null],
        ['CAFÉ EN POLVO', '500 GRAMOS', 15900, 5, 'CAFÉ CÓRDOBA'],
    ];

    $list = PriceList::factory()->create(['provider_id' => $papers->id, 'name' => 'LISTA '.now()->year,
        'valid_from' => now()->startOfYear()->toDateString(), 'valid_to' => now()->endOfYear()->toDateString()]);
    PriceList::factory()->create(['provider_id' => $papers->id, 'name' => 'LISTA '.(now()->year - 1),
        'valid_from' => now()->subYear()->startOfYear()->toDateString(), 'valid_to' => now()->subYear()->endOfYear()->toDateString(), 'status' => Status::Inactive]);
    PriceList::factory()->create(['provider_id' => $cleaning->id, 'name' => 'LISTA ASEO '.now()->year,
        'valid_from' => now()->startOfYear()->toDateString(), 'valid_to' => null]);

    foreach ($catalog as $index => [$name, $unit, $price, $vat, $brand]) {
        $article = Article::factory()->create(['code' => sprintf('ART-%04d', $index + 1), 'name' => $name, 'unit' => $unit, 'brand' => $brand, 'preferred_provider_id' => $papers->id]);
        PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => $article->id, 'unit_price' => $price, 'vat_rate' => $vat]);
    }

    $page = visit('/administrative/price-lists')->resize(1920, 1000);
    $page->wait(1);
    $page->script("[...document.querySelectorAll('#page_layout tbody tr')].find((row) => row.textContent.includes('LISTA ".now()->year."') && row.textContent.includes('PAPELERÍA')).querySelector('td:nth-child(2)').click()");
    $page->wait(2);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-price-lists/01-overview', [
        ['#page_layout tr.table-active', '1'],
        ['#page_layout tr.table-active td:nth-child(4)', '2'],
        ['#page_layout .col-xxl-7 tbody tr:first-child td:nth-child(4)', '3'],
        ['#page_layout .col-xxl-7 [aria-label="Importar desde Excel / CSV"]', '4'],
    ], '#page_layout');

    supplyGuideDispatch($page, 'open-price-list-item-edit', ['itemId' => PriceListItem::query()->orderBy('id')->value('id')]);

    guideShot($page, 'supplies-price-lists/02-item-form', [
        ['.app-modal.show #price-item-article', '1'], ['.app-modal.show #price-item-unit-price', '2'],
        ['.app-modal.show #price-item-vat', '3'],
    ], '.app-modal.show .modal-content');
});

/**
 * Datos ficticios del proceso de requisiciones: períodos del año en curso, artículos por categoría y
 * empleados habilitados con requisiciones en distintos estados.
 *
 * @return array{admin: User, employee: User, requisition: Requisition}
 */
function supplyGuideRequisitions(): array
{
    test()->seed(CharacteristicOptionSeeder::class);
    // Fecha fija para que las capturas no dependan del día en que se generan: el 10/10/2026 NOV–DIC 2026
    // recibe pedidos (se pide del 01/10 al 20/10, el mes anterior al período).
    test()->travelTo('2026-10-10 09:00');
    app(GeneratePeriods::class)->execute(2026);
    app(GeneratePeriods::class)->execute(2027);
    $period = Period::active();

    // Proceso y sede ficticios con nombres legibles (la requisición los copia al crearse).
    $process = Process::factory()->create(['name' => 'Administrativo']);
    $office = ServicePoint::factory()->create(['code' => '1', 'name' => 'OFICINA PRINCIPAL', 'abbreviation' => 'OFP', 'type' => ServicePointType::Headquarters]);
    $base = ['process_id' => $process->id, 'service_point_id' => $office->id, 'can_request_supplies' => true];

    $admin = actingAsAdmin();
    $admin->update(['name' => 'Laura', 'lastname' => 'Méndez Ríos', ...$base]);
    // Sin rol: la factory asigna uno al azar y el empleado vería botones de Administrativa.
    $employee = User::factory()->create(['name' => 'Andrés', 'lastname' => 'Galeano Pérez', 'identification' => '1067000222', 'role_id' => null, ...$base]);
    $other = User::factory()->create(['name' => 'Paola', 'lastname' => 'Rivas Díaz', 'identification' => '1067000333', ...$base]);
    // Director ficticio del proceso: revisa las requisiciones enviadas (paso 8).
    $director = User::factory()->create(['name' => 'Carlos', 'lastname' => 'Rojas Díaz', 'identification' => '1067000111', ...$base]);
    $process->update(['director_id' => $director->id]);

    $provider = supplyGuideProvider('PAPELERÍA EJEMPLO S.A.S.', '900111222');
    $articles = collect([
        ['RESALTADOR AMARILLO', 'Papelería', 'UNIDAD', 2],
        ['LAPICERO NEGRO', 'Papelería', 'UNIDAD', 3],
        ['GANCHOS LEGAJADORES', 'Papelería', 'CAJA X 20', 1],
        ['CINTA TRANSPARENTE ANCHA', 'Papelería', 'UNIDAD', null],
        ['JABÓN LÍQUIDO PARA MANOS', 'Aseo', 'GALÓN X 4 LITROS', 1],
        ['CAFÉ EN POLVO', 'Cafetería', '500 GRAMOS', 2],
    ])->map(fn (array $row, int $index) => Article::factory()->create([
        'code' => sprintf('ART-%04d', $index + 1), 'name' => $row[0], 'category' => $row[1], 'unit' => $row[2],
        'max_request_quantity' => $row[3], 'preferred_provider_id' => $provider->id,
    ]));

    $workflow = app(RequisitionWorkflow::class);
    $lines = app(ManageRequisitionLines::class);

    test()->actingAs($admin);
    $requisition = $workflow->create($admin, $period, 'Papelería');
    $lines->save($requisition, ['article_id' => $articles[0]->id, 'requested_quantity' => 4, 'observations' => 'Colores surtidos']);
    $lines->save($requisition, ['article_id' => $articles[1]->id, 'requested_quantity' => 6]);
    $workflow->create($admin, $period, 'Cafetería');

    test()->actingAs($employee);
    $sent = $workflow->create($employee, $period, 'Papelería');
    $lines->save($sent, ['article_id' => $articles[2]->id, 'requested_quantity' => 2]);
    $lines->save($sent, ['article_id' => $articles[3]->id, 'requested_quantity' => 4, 'observations' => 'Para empacar el archivo']);
    $workflow->submit($sent);
    $aseo = $workflow->create($employee, $period, 'Aseo');
    $lines->save($aseo, ['article_id' => $articles[4]->id, 'requested_quantity' => 2]);
    $workflow->submit($aseo);

    // El director ajusta la de aseo: queda revisada para las capturas del resultado.
    test()->actingAs($director);
    $aseoLine = $aseo->items()->firstOrFail();
    app(RequisitionReview::class)->adjust($aseo, [$aseoLine->id => 1], 'Queda un galón en la bodega del piso.');

    test()->actingAs($other);
    $workflow->create($other, $period, 'Papelería');

    test()->actingAs($admin);

    return ['admin' => $admin, 'employee' => $employee, 'director' => $director, 'requisition' => $requisition, 'sent' => $sent, 'reviewed' => $aseo];
}

it('genera las capturas de períodos, parámetros y requisiciones de Administrativa', function (): void {
    supplyGuideRequisitions();

    $page = visit('/administrative/periods')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-periods/01-list', [
        ['#periods-generate', '1'],
        ['#periods-settings', '2'],
        ['#data-table-page thead tr:nth-child(2) th:nth-child(4)', '3'],
        ['#data-table-page tbody tr:first-child td:nth-child(5)', '4'],
        ['#data-table-page tbody tr:first-child td:nth-child(7)', '5'],
    ], '#page_layout .card');

    $page->resize(1600, 1300);
    $page->script("document.querySelector('#periods-settings').click()");
    $page->wait(1);

    guideShot($page, 'supplies-periods/02-settings', [
        ['.app-modal.show #settings-period-months', '1'], ['.app-modal.show #settings-cutoff-day', '2'], ['.app-modal.show #settings-review-days', '3'],
        ['.app-modal.show #settings-manager-positions', '4'],
    ], '.app-modal.show .modal-content');

    $page = visit('/administrative/periods/requisitions')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-periods/03-requisitions', [
        ['#requisitions-extraordinary', '1'],
        ['#requisitions-extension', '2'],
        ['#requisitions-expiry-approval', '3'],
        ['#data-table-page tbody tr:first-child td:nth-child(2) a', '4'],
        ['#data-table-page tbody tr:nth-child(2) td:nth-child(9)', '5'],
    ], '#page_layout .card');

    $page->script("document.querySelector('#requisitions-extraordinary').click()");
    $page->wait(1);
    $page->type('#extra-justification', 'Visita de la junta directiva el viernes: se requiere cafetería adicional.');

    guideShot($page, 'supplies-periods/04-extraordinary', [
        ['.app-modal.show #extra-user', '1'], ['.app-modal.show #extra-period', '2'], ['.app-modal.show #extra-justification', '3'],
    ], '.app-modal.show .modal-content');

    $page = visit('/administrative/periods/requisitions')->resize(1600, 900);
    $page->script("document.querySelector('#requisitions-extension').click()");
    $page->wait(1);
    $page->select('#ext-process', (string) Process::query()->where('name', 'Administrativo')->value('id'));
    $page->select('#ext-reason', 'Incapacidad');
    $page->type('#ext-observations', 'Incapacidad médica de tres días del director.');

    guideShot($page, 'supplies-periods/05-extension', [
        ['.app-modal.show #ext-process', '1'], ['.app-modal.show #ext-reason', '2'], ['.app-modal.show #ext-ends-on', '3'], ['.app-modal.show #ext-observations', '4'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de Mis requisiciones', function (): void {
    ['requisition' => $requisition, 'employee' => $employee, 'reviewed' => $reviewed] = supplyGuideRequisitions();

    $page = visit('/administrative/my-requisitions')->resize(1600, 1000);
    $page->wait(1);
    $page->script("document.querySelector('#page_layout').style.padding = '24px 12px 12px 28px'");

    guideShot($page, 'supplies-requisitions/01-index', [
        ['#page_layout .card:first-child .card-header p', '1'],
        ['#my-requisitions-categories', '2'],
        ['#page_layout .card:last-child .card-header', '3'],
    ], '#page_layout');

    $page = visit('/administrative/my-requisitions/'.$requisition->id)->resize(1600, 1100);
    $page->wait(1);

    guideShot($page, 'supplies-requisitions/02-show', [
        ['#requisition-article', '1'],
        ['#requisition-quantity', '2'],
        ['.document-lines-table tbody tr:first-child', '3'],
        ['#requisition-copy', '4'],
        ['#requisition-submit', '5'],
    ], '#page_layout');

    test()->actingAs($employee);
    $page = visit('/administrative/my-requisitions/'.$reviewed->id)->resize(1600, 1000);
    $page->wait(1);

    guideShot($page, 'supplies-requisitions/03-reviewed', [
        ['#requisition-review-section', '1'],
        ['.document-lines-table thead th:nth-child(5)', '2'],
    ], '#page_layout');
});

it('genera las capturas del consolidado, la entrega y el recibido', function (): void {
    ['admin' => $admin, 'employee' => $employee, 'director' => $director, 'sent' => $sent] = supplyGuideRequisitions();

    // Los ganchos son de inventario con 1 en el kardex: de los 2 aprobados, 1 sale del inventario y 1 se compra.
    $hooks = Article::query()->where('name', 'GANCHOS LEGAJADORES')->firstOrFail();
    $hooks->update(['is_stocked' => true]);
    app(RegisterKardexMovement::class)->execute($hooks->fresh(), KardexMovementType::Opening, 1, today());

    // Precios ficticios de la lista vigente del proveedor de papelería (antes de IVA).
    $list = PriceList::factory()->create(['provider_id' => $hooks->preferred_provider_id, 'name' => 'LISTA 2026',
        'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']);
    foreach (['GANCHOS LEGAJADORES' => 6200, 'CINTA TRANSPARENTE ANCHA' => 3900] as $name => $price) {
        PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => Article::query()->where('name', $name)->value('id'),
            'unit_price' => $price, 'vat_rate' => 19]);
    }

    test()->actingAs($director);
    app(RequisitionReview::class)->approve($sent->fresh());

    // Después del plazo de revisión de NOV–DIC 2026 (corte 20/10, revisión hasta el 22/10).
    test()->travelTo('2026-10-23 09:00');
    test()->actingAs($admin);

    $page = visit('/administrative/periods/consolidation')->resize(1600, 900);
    $page->wait(1);
    $page->script("document.querySelector('#category-tile-papeleria').click()");
    $page->wait(1);

    guideShot($page, 'supplies-deliveries/01-consolidation', [
        ['#consolidation-period', '1'],
        ['#consolidation-categories', '2'],
        ['#consolidation-summary', '3'],
        ['#consolidation-table thead th:nth-child(5)', '4'],
        ['#consolidation-table thead th:nth-child(6)', '5'],
        ['#consolidation-export', '6'],
        ['#consolidation-start', '7'],
        ['#consolidation-table thead th:last-child', '8'],
        ['#consolidation-search', '9'],
    ], '#page_layout .card');

    app(RequisitionManagement::class)->start($sent->period()->firstOrFail(), 'Papelería');

    // Entrega masiva desde el consolidado (solo se abre el modal; la entrega se registra abajo desde la requisición).
    $page = visit('/administrative/periods/consolidation')->resize(1600, 1000);
    $page->wait(1);
    $page->script("[...document.querySelectorAll('.consolidation-category')].find((box) => box.innerText.includes('Papelería'))?.click()");
    $page->wait(1);
    $page->script("document.querySelector('#consolidation-bulk-deliver').click()");
    $page->wait(1);
    $page->type('#bulk-observations', 'Ruta del jueves');

    guideShot($page, 'supplies-deliveries/03-bulk-delivery', [
        ['.app-modal.show #bulk-delivery-lines tbody tr:first-child td:first-child', '1'],
        ['.app-modal.show #bulk-delivery-lines thead th:nth-child(6)', '2'],
        ['.app-modal.show #bulk-delivered-on', '3'],
        ['.app-modal.show .app-modal-submit', '4'],
    ], '.app-modal.show .modal-content');
    $page->script("document.querySelector('.app-modal.show .btn-light').click()");

    $page = visit('/administrative/my-requisitions/'.$sent->id)->resize(1600, 1000);
    $page->wait(1);
    $page->script("document.querySelector('#requisition-deliver').click()");
    $page->wait(1);
    $page->type('#delivery-observations', 'Enviado con la ruta del jueves');

    guideShot($page, 'supplies-deliveries/02-delivery', [
        ['.app-modal.show #delivery-lines thead th:nth-child(2)', '1'],
        ['.app-modal.show #delivery-lines thead th:nth-child(3)', '2'],
        ['.app-modal.show #delivery-lines tbody tr:first-child td:nth-child(4)', '3'],
        ['.app-modal.show #delivery-lines tbody tr:first-child td:nth-child(5)', '4'],
        ['.app-modal.show #delivery-date', '5'],
    ], '.app-modal.show .modal-content');

    $line = $sent->items()->where('article_id', $hooks->id)->firstOrFail();
    app(RequisitionDeliveries::class)->deliver($sent->fresh(), [$line->id => ['quantity' => 1]], today(), 'Enviado con la ruta del jueves');

    test()->actingAs($employee);
    $page = visit('/administrative/my-requisitions')->resize(1600, 1000);
    $page->wait(1);

    guideShot($page, 'supplies-requisitions/04-pending-receipt', [
        ['#my-requisitions-pending-receipt', '1'],
    ], '#page_layout .card.mb-4');

    $page = visit('/administrative/my-requisitions/'.$sent->id)->resize(1600, 1300);
    $page->wait(1);

    guideShot($page, 'supplies-requisitions/05-receipt', [
        ['#requisition-delivery-lines thead th:nth-child(7)', '1'],
        ['#requisition-deliveries .border', '2'],
        ['[id^="delivery-confirm-"]', '3'],
        ['[id^="delivery-issue-"]', '4'],
    ], '#requisition-delivery-panel');
});

it('genera las capturas de las órdenes de compra', function (): void {
    ['admin' => $admin, 'director' => $director, 'sent' => $sent] = supplyGuideRequisitions();

    // Precios ficticios de la lista vigente del proveedor de papelería y requisición aprobada por el director.
    $hooks = Article::query()->where('name', 'GANCHOS LEGAJADORES')->firstOrFail();
    $list = PriceList::factory()->create(['provider_id' => $hooks->preferred_provider_id, 'name' => 'LISTA 2026', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']);
    foreach (['GANCHOS LEGAJADORES' => 6200, 'CINTA TRANSPARENTE ANCHA' => 3900] as $name => $price) {
        PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => Article::query()->where('name', $name)->value('id'),
            'unit_price' => $price, 'vat_rate' => 19]);
    }

    test()->actingAs($director);
    app(RequisitionReview::class)->approve($sent->fresh());

    // Datos ficticios de entrega y pago que traen las órdenes.
    app(CompanySettings::class)->fill(['purchase_delivery_place' => 'Calle 27 # 4-15, Montería', 'purchase_delivery_time' => '5 días hábiles'])->save();
    ProviderLinkage::query()->where('provider_id', $hooks->preferred_provider_id)->update(['payment_condition' => 'Crédito', 'payment_term' => '30 días']);

    test()->travelTo('2026-10-23 09:00');
    test()->actingAs($admin);
    app(RequisitionManagement::class)->start($sent->period()->firstOrFail(), 'Papelería');
    ['orders' => [$order]] = app(GeneratePurchaseOrders::class)->execute($sent->period()->firstOrFail(), 'Papelería');

    $page = visit('/administrative/purchase-orders')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-purchase-orders/01-list', [
        ['#data-table-page tbody tr:first-child td:nth-child(2) a', '1'],
        ['#data-table-page tbody tr:first-child td:nth-child(6)', '2'],
        ['#data-table-page tbody tr:first-child td:nth-child(9)', '3'],
        ['.table-actions .btn-primary', '4'],
        ['#data-table-page tbody tr:first-child td:nth-child(10)', '5'],
    ], '#page_layout .card');

    $page = visit('/administrative/purchase-orders/'.$order->id)->resize(1600, 1200);
    $page->wait(1);

    guideShot($page, 'supplies-purchase-orders/02-show', [
        ['#purchase-order-delivery-section', '1'],
        ['#purchase-order-lines tbody', '2'],
        ['#purchase-order-lines tfoot', '3'],
        ['#purchase-order-review', '4'],
        ['#purchase-order-pdf', '5'],
    ], '#page_layout');

    $workflow = app(PurchaseOrderWorkflow::class);
    $workflow->review($order->fresh());
    test()->actingAs($director);
    $workflow->approve($order->fresh());
    test()->actingAs($admin);

    $page = visit('/administrative/purchase-orders/'.$order->id)->resize(1600, 1000);
    $page->wait(1);
    $page->script("document.querySelector('#purchase-order-receive').click()");
    $page->wait(1);
    $page->type('#po-document', 'FV-1024');

    guideShot($page, 'supplies-purchase-orders/03-receive', [
        ['.app-modal.show #po-receive-lines tbody tr:first-child td:last-child', '1'],
        ['.app-modal.show #po-received-on', '2'],
    ], '.app-modal.show .modal-content');

    // El proveedor no entregará la primera línea: se libera su faltante.
    $page = visit('/administrative/purchase-orders/'.$order->id)->resize(1600, 1000);
    $page->wait(1);
    $page->script("document.querySelector('[id^=\"po-release-\"]').click()");
    $page->wait(1);
    $page->type('#po-release-reason', 'El proveedor no tiene existencias');

    guideShot($page, 'supplies-purchase-orders/04-release', [
        ['.app-modal.show #po-release-summary', '1'],
        ['.app-modal.show #po-release-reason', '2'],
    ], '.app-modal.show .modal-content');

    // La misma línea de la captura (la primera de la tabla).
    $line = $order->items()->where('description', 'CINTA TRANSPARENTE ANCHA')->firstOrFail();
    $workflow->releaseShortage($line, 'El proveedor no tiene existencias');

    // Lo liberado se compra por caja menor desde el consolidado.
    $page = visit('/administrative/periods/consolidation')->resize(1600, 1000);
    $page->wait(1);
    $page->script("[...document.querySelectorAll('.consolidation-category')].find((box) => box.innerText.includes('Papelería'))?.click()");
    $page->wait(1);
    $page->script("document.querySelector('#consolidation-petty-cash').click()");
    $page->wait(1);
    $page->script("document.querySelector('.app-modal.show #petty-cash-lines tbody tr:first-child .btn-link').click()");
    $page->wait(1);
    $page->type('#petty-document', 'RC-0457');

    guideShot($page, 'supplies-deliveries/04-petty-cash', [
        ['.app-modal.show #petty-cash-lines thead th:nth-child(2)', '1'],
        ['.app-modal.show #petty-cash-lines tbody tr:first-child td:last-child', '2'],
        ['.app-modal.show #petty-document', '3'],
        ['.app-modal.show .app-modal-submit', '4'],
    ], '.app-modal.show .modal-content');
});

it('genera las capturas de Revisar requisiciones y de la campana', function (): void {
    ['director' => $director, 'sent' => $sent] = supplyGuideRequisitions();
    test()->actingAs($director);

    // Historial ficticio del empleado (requisiciones Cerradas de los dos bimestres anteriores, 2 rollos de cinta en cada
    // uno): la cinta pedida queda sobre el consumo y los ganchos, nuevos para el empleado.
    $tape = Article::query()->where('name', 'CINTA TRANSPARENTE ANCHA')->sole();
    $previous = Period::query()->whereDate('starts_on', '<', $sent->loadMissing('period')->period->starts_on->toDateString())->orderByDesc('starts_on')->limit(2)->get();
    foreach ($previous as $period) {
        $closed = Requisition::factory()->create(['period_id' => $period->id, 'user_id' => $sent->user_id, 'category' => 'Papelería',
            'status' => RequisitionStatus::Closed, 'service_point_id' => $sent->service_point_id]);
        $closed->items()->create(['article_id' => $tape->id, 'requested_quantity' => 2, 'approved_quantity' => 2, 'delivered_quantity' => 2]);
    }

    $page = visit('/administrative/reviews')->resize(1600, 900);
    supplyGuideSpreadToolbar($page);

    guideShot($page, 'supplies-reviews/01-index', [
        ['#data-table-page thead tr:nth-child(2) th:nth-child(7)', '1'],
        ['#data-table-page tbody tr:first-child td:nth-child(2) a', '2'],
        ['#data-table-page tbody tr:first-child td:nth-child(9)', '3'],
    ], '#page_layout .card');

    $page = visit('/administrative/reviews/'.$sent->id)->resize(1600, 1100);
    $page->wait(1);

    guideShot($page, 'supplies-reviews/02-show', [
        ['#requisition-approve', '1'],
        ['#requisition-adjust', '2'],
        ['#requisition-reject', '3'],
        ['#requisition-review-section', '4'],
        ['#requisition-consumption-summary', '5'],
        ['.document-lines-table tbody tr:last-child .badge', '6'],
    ], '#page_layout');

    $page->script("document.querySelector('#requisition-adjust').click()");
    $page->wait(1);
    $page->script("const input = document.querySelector('#review-quantities tbody tr:last-child input'); input.value = 2; input.dispatchEvent(new Event('input'));");
    $page->type('#review-comment', 'Se aprueban 2 rollos: hay cinta en el archivo.');

    guideShot($page, 'supplies-reviews/03-adjust', [
        ['.app-modal.show #review-quantities tbody tr:last-child td:last-child', '1'], ['.app-modal.show #review-comment', '2'],
    ], '.app-modal.show .modal-content');

    // Campana del director con los avisos de las requisiciones enviadas.
    $page = visit('/dashboard')->resize(1440, 900);
    $page->wait(1);
    $page->script("document.querySelector('#notification-drop').click()");
    $page->wait(1);

    guideShot($page, 'getting-started/11-notifications', [
        ['#notification-drop', '1'],
        ['.notification-bell-item', '2'],
        ['#notifications-read-all', '3'],
    ]);
});

it('genera la captura del reporte de entregas de requisiciones', function (): void {
    ['admin' => $admin, 'director' => $director, 'sent' => $sent] = supplyGuideRequisitions();

    // Ganchos de inventario: la requisición de Andrés se aprueba, se gestiona y se le entrega sin que confirme.
    $hooks = Article::query()->where('name', 'GANCHOS LEGAJADORES')->firstOrFail();
    $hooks->update(['is_stocked' => true]);
    app(RegisterKardexMovement::class)->execute($hooks->fresh(), KardexMovementType::Opening, 10, today());

    test()->actingAs($director);
    app(RequisitionReview::class)->approve($sent->fresh());

    test()->travelTo('2026-10-23 09:00');
    test()->actingAs($admin);
    app(RequisitionManagement::class)->start($sent->period()->firstOrFail(), 'Papelería');
    $line = $sent->items()->where('article_id', $hooks->id)->firstOrFail();
    app(RequisitionDeliveries::class)->deliver($sent->fresh(), [$line->id => ['quantity' => 2]], '2026-10-23', 'Ruta del jueves');

    // Ocho días hábiles después: la entrega sin confirmar ya supera la alerta de 5 días.
    test()->travelTo('2026-11-05 09:00');

    $page = visit('/reports/administrative/requisition-deliveries')->resize(1600, 1000);
    $page->wait(1);
    // Oculta columnas secundarias (como lo haría el usuario con el botón de columnas) para que quepa "Sin confirmar".
    $page->script("const report = Livewire.all().find((component) => component.name === 'administrative::pages.requisition-delivery-report');"
        ."['position', 'process', 'type', 'not_delivered', 'issue'].forEach((column) => report.\$wire.toggleColumn(column));");
    $page->wait(1.5);
    $page->script("document.querySelector('.table-actions-group').style.gap = '16px'; document.querySelector('.table-actions-group').style.display = 'flex'");

    guideShot($page, 'reports-requisition-deliveries/01-report', [
        ['#report-period', '1'],
        ['#report-situations', '2'],
        ['#data-table-page thead tr:nth-child(2)', '3'],
        ['#data-table-page thead th:nth-child(8)', '4'],
        ['[data-overdue="yes"]', '5'],
        ['#report-export', '6'],
    ], '#page_layout .card');
});

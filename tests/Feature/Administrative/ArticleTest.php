<?php

use App\Actions\Imports\ImportRows;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use Database\Seeders\CharacteristicSeeder;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Imports\ArticleImporter;
use Modules\Administrative\App\Livewire\Articles\ArticleFormModal;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\Database\Seeders\AdministrativeArticleSeeder;

/** Proveedor con vinculación administrativa activa. */
function administrativeProvider(array $attributes = []): Provider
{
    $provider = Provider::factory()->create($attributes);
    ProviderLinkage::factory()->create([
        'provider_id' => $provider->id, 'scope' => ProviderScope::Administrative, 'status' => ProviderLinkageStatus::Active,
    ]);

    return $provider;
}

/** Opciones de la característica de unidades. */
function articleUnits(array $names = ['UNIDAD', 'CAJA X 20']): void
{
    test()->seed(CharacteristicSeeder::class);
    $categories = Characteristic::where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail();
    foreach (['Papelería', 'Aseo', 'Cafetería'] as $category) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $categories->id, 'name' => $category], ['status' => Status::Active]);
    }
    $characteristic = Characteristic::where('code', Article::UNIT_CHARACTERISTIC_CODE)->firstOrFail();

    foreach ($names as $name) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $characteristic->id, 'name' => $name], ['status' => Status::Active]);
    }
}

/** Archivo CSV temporal con las filas dadas (la primera es el encabezado). */
function articlesCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'articles').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'articulos.csv', 'text/csv', null, true);
}

it('muestra la pantalla solo con el permiso de lectura', function (): void {
    Article::factory()->create(['name' => 'RESALTADOR AMARILLO']);

    $this->actingAs(userWith('supply-articles-read'))->get(route('supply-articles.index'))
        ->assertOk()->assertSee('Artículos')->assertSee('RESALTADOR AMARILLO');

    $this->actingAs(userWith())->get(route('supply-articles.index'))->assertForbidden();
});

it('no elimina un artículo en uso, solo uno sin movimientos ni documentos', function (): void {
    $user = userWith('supply-articles-delete');
    $used = Article::factory()->create(['is_stocked' => true]);
    $unused = Article::factory()->create();
    app(RegisterKardexMovement::class)->execute($used, KardexMovementType::Opening, 5, now());

    expect($user->can('delete', $used))->toBeFalse()
        ->and($user->can('delete', $unused))->toBeTrue();
});

it('crea un artículo con consecutivo, nombre en mayúscula y foto', function (): void {
    Storage::fake('public');
    articleUnits();
    $provider = administrativeProvider();

    Livewire::actingAs(actingAsAdmin())
        ->test(ArticleFormModal::class)
        ->call('openCreate')
        ->set('form.name', '  resaltador   amarillo ')
        ->set('form.category', 'Papelería')
        ->set('form.unit', 'CAJA X 20')
        ->set('form.preferred_provider_id', $provider->id)
        ->set('form.max_request_quantity', '5')
        ->set('image', UploadedFile::fake()->image('resaltador.png'))
        ->call('save')
        ->assertHasNoErrors();

    $article = Article::firstOrFail();

    expect($article->code)->toBe('ART-0001')
        ->and($article->name)->toBe('RESALTADOR AMARILLO')
        ->and($article->max_request_quantity)->toBe(5)
        ->and($article->status)->toBe(Status::Active);

    Storage::disk('public')->assertExists($article->image_path);

    // El siguiente consecutivo cuenta los eliminados; el nombre se repite sin importar mayúsculas.
    $article->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test(ArticleFormModal::class)
        ->call('openCreate')
        ->set('form.name', 'Resaltador Amarillo')
        ->set('form.category', 'Papelería')
        ->set('form.unit', 'UNIDAD')
        ->set('form.preferred_provider_id', $provider->id)
        ->call('save')
        ->assertHasErrors(['form.name' => 'unique'])
        ->set('form.name', 'Resaltador verde')
        ->call('save')
        ->assertHasNoErrors();

    expect(Article::where('name', 'RESALTADOR VERDE')->value('code'))->toBe('ART-0002');
});

it('solo acepta unidades de la característica y proveedores administrativos activos', function (): void {
    articleUnits();
    $commercialOnly = Provider::factory()->create();
    ProviderLinkage::factory()->create(['provider_id' => $commercialOnly->id, 'scope' => ProviderScope::Commercial, 'status' => ProviderLinkageStatus::Active]);

    Livewire::actingAs(actingAsAdmin())
        ->test(ArticleFormModal::class)
        ->call('openCreate')
        ->set('form.name', 'Café')
        ->set('form.category', 'Cafetería')
        ->set('form.unit', 'BULTO')
        ->set('form.preferred_provider_id', $commercialOnly->id)
        ->call('save')
        ->assertHasErrors(['form.unit' => 'in', 'form.preferred_provider_id' => 'in']);
});

it('niega crear sin permiso', function (): void {
    Livewire::actingAs(userWith('supply-articles-read'))
        ->test(ArticleFormModal::class)
        ->call('openCreate')
        ->assertForbidden();
});

it('filtra por categoría, proveedor e inventario propio', function (): void {
    $papeleria = administrativeProvider(['name' => 'PAPELERIA DE LA COSTA SAS']);
    Article::factory()->create(['name' => 'LAPICERO NEGRO', 'preferred_provider_id' => $papeleria->id]);
    Article::factory()->create(['name' => 'AZÚCAR', 'category' => 'Cafetería', 'is_stocked' => true]);

    Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.article-index')
        ->set('filterCategory', 'Cafetería')
        ->assertSee('AZÚCAR')->assertDontSee('LAPICERO NEGRO')
        ->set('filterCategory', '')
        ->set('filterProvider', 'costa')
        ->assertSee('LAPICERO NEGRO')->assertDontSee('AZÚCAR')
        ->set('filterProvider', '')
        ->set('filterStocked', '1')
        ->assertSee('AZÚCAR')->assertDontSee('LAPICERO NEGRO');
});

it('importa artículos nuevos y actualiza los existentes por código', function (): void {
    articleUnits();
    $provider = administrativeProvider(['identification' => '901098182']);
    $existing = Article::factory()->create(['code' => 'ART-0007', 'name' => 'GRAPAS', 'preferred_provider_id' => $provider->id]);

    $result = app(ImportRows::class)->execute(new ArticleImporter, articlesCsv([
        ['code', 'name', 'category', 'unit', 'provider_nit', 'is_stocked', 'status'],
        ['', 'clips mariposa', 'Papelería', 'caja x 20', '901098182', 'Sí', ''],
        ['ART-0007', 'grapas estándar', 'Aseo', '', '', 'No', 'Inactivo'],
    ]));

    expect($result->errors)->toBe([])->and($result->created)->toBe(1)->and($result->updated)->toBe(1);

    $new = Article::where('name', 'CLIPS MARIPOSA')->firstOrFail();
    expect($new->code)->toBe('ART-0008')
        ->and($new->unit)->toBe('CAJA X 20')
        ->and($new->is_stocked)->toBeTrue()
        ->and($existing->refresh()->name)->toBe('GRAPAS ESTÁNDAR')
        ->and($existing->category)->toBe('Aseo')
        ->and($existing->status)->toBe(Status::Inactive);
});

it('rechaza filas de importación inválidas sin guardar nada', function (): void {
    articleUnits();
    administrativeProvider(['identification' => '901098182']);
    Article::factory()->create(['name' => 'GRAPAS']);

    $result = app(ImportRows::class)->execute(new ArticleImporter, articlesCsv([
        ['code', 'name', 'category', 'unit', 'provider_nit'],
        ['', 'Clips', 'Papelería', 'UNIDAD', '901098182'],
        ['', 'grapas', 'Papelería', 'UNIDAD', '901098182'],
        ['ART-9999', 'Otro', 'Papelería', 'UNIDAD', '901098182'],
        ['', 'Tinta', 'Papelería', 'BULTO', '123'],
    ]));

    expect($result->failed())->toBeTrue()
        ->and(implode(' ', $result->errors))->toContain('Fila 3')->toContain('Fila 4')->toContain('Fila 5')
        ->and(Article::count())->toBe(1);
});

it('carga los artículos de la hoja administrative_articles', function (): void {
    if (! DatabaseWorkbook::exists()) {
        $this->markTestSkipped('Falta database/DB.xlsx.');
    }

    $this->seed(CharacteristicSeeder::class);
    administrativeProvider(['identification' => '901098182']);
    administrativeProvider(['identification' => '812001561']);

    $this->seed(AdministrativeArticleSeeder::class);

    // La hoja ya viene depurada (sin "BOLSAS(NO UTILIZAR)" ni repetidos): un artículo por fila. Los ids del
    // sistema anterior de los repetidos quedan en el artículo que se conservó (para la carga del historial).
    $rows = count(DatabaseWorkbook::rows('administrative_articles'));
    expect(Article::count())->toBe($rows)
        ->and(Article::where('name', 'like', 'BOLSAS(NO UTILIZAR)%')->exists())->toBeFalse()
        ->and(Article::where('name', 'LAPICERO PERMANENTE NEGRO')->firstOrFail()->legacy_ids)->toBe([2, 36])
        ->and(Article::where('name', 'GRAPAS ESTANDAR CAJA')->firstOrFail()->brand)->toBe('TRITON')
        ->and(Article::where('name', 'CAFÉ EN POLVO X 250 GRAMOS - SELLO ROJO')->exists())->toBeFalse()
        ->and(Article::where('name', 'LAVAPLATOS EN BARRA')->firstOrFail()->legacy_ids)->toBe([94, 103])
        // 28 de inventario más los 5 de archivo (cajas, carpetas y AZ) pasados al kardex el 2026-11-23.
        ->and(Article::where('is_stocked', true)->count())->toBe(33)
        ->and(Article::where('name', 'CAJA PARA ARCHIVO')->firstOrFail()->only(['is_stocked', 'min_stock']))->toBe(['is_stocked' => true, 'min_stock' => 10])
        ->and(Article::whereRaw('name <> UPPER(name)')->count())->toBe(0)
        ->and(Article::where('name', 'TOALLAS DE MANO DOBLADAS X150X24')->value('category'))->toBe('Aseo')
        ->and(Article::where('name', 'BANDAS DE CAUCHO (BOLSA*1KILO)')->value('category'))->toBe('Papelería')
        ->and(Article::where('name', 'BANDAS DE CAUCHO CAJA X 20')->value('unit'))->toBe('CAJA X 20');

    // Idempotente.
    $this->seed(AdministrativeArticleSeeder::class);
    expect(Article::count())->toBe($rows);
});

it('registra los parámetros del proceso de requisiciones', function (): void {
    $settings = app(AdministrativeSettings::class);

    expect($settings->cutoff_day)->toBe(20)
        ->and($settings->review_business_days)->toBe(2)
        ->and($settings->delivery_mode)->toBe('single');
});

it('duplica un artículo con código nuevo, nombre -COPIA, inactivo y su propia foto', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put(Article::IMAGE_DIRECTORY.'/resaltador.png', 'foto');
    $source = Article::factory()->create([
        'code' => 'ART-0001', 'name' => 'RESALTADOR', 'is_stocked' => true, 'min_stock' => 5, 'max_request_quantity' => 3,
        'legacy_ids' => [1, 2], 'image_path' => Article::IMAGE_DIRECTORY.'/resaltador.png',
    ]);
    app(RegisterKardexMovement::class)->execute($source, KardexMovementType::Opening, 40, now());

    $page = Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.article-index')
        ->set('selected', [(string) $source->id])
        ->call('duplicateSelected')
        ->call('duplicateSelected');

    $copy = Article::where('name', 'RESALTADOR-COPIA')->firstOrFail();
    // El segundo clic duplica la copia, que quedó seleccionada.
    $second = Article::where('name', 'RESALTADOR-COPIA-COPIA')->firstOrFail();

    expect($copy->code)->toBe('ART-0002')
        ->and($copy->status)->toBe(Status::Inactive)
        ->and($copy->stock_quantity)->toBe(0)
        ->and($copy->legacy_ids)->toBeNull()
        ->and($copy->kardexMovements()->exists())->toBeFalse()
        ->and($copy->min_stock)->toBe(5)
        ->and($copy->max_request_quantity)->toBe(3)
        ->and($copy->preferred_provider_id)->toBe($source->preferred_provider_id)
        ->and($copy->image_path)->not->toBe($source->image_path)
        ->and($second->code)->toBe('ART-0003');

    Storage::disk('public')->assertExists($copy->image_path);
    $page->assertSet('selected', [(string) $second->id]);
});

it('niega duplicar sin permiso de crear artículos', function (): void {
    $article = Article::factory()->create();

    Livewire::actingAs(userWith('supply-articles-read'))
        ->test('administrative::pages.article-index')
        ->set('selected', [(string) $article->id])
        ->call('duplicateSelected')
        ->assertForbidden();
});

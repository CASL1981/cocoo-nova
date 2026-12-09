<?php

use App\Actions\Imports\ImportRows;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Support\VatRates;
use Database\Seeders\CharacteristicSeeder;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\SavePriceList;
use Modules\Administrative\App\Actions\SavePriceListItem;
use Modules\Administrative\App\Imports\PriceListItemImporter;
use Modules\Administrative\App\Livewire\PriceLists\PriceListFormModal;
use Modules\Administrative\App\Livewire\PriceLists\PriceListItemFormModal;
use Modules\Administrative\App\Livewire\PriceLists\PriceListItemList;
use Modules\Administrative\App\Livewire\PriceLists\PriceListList;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use Modules\Administrative\Database\Seeders\AdministrativeArticleSeeder;
use Modules\Administrative\Database\Seeders\PriceListSeeder;

// Tarifas de IVA vigentes de la característica (0, 5 y 19 %).
beforeEach(function (): void {
    $characteristic = Characteristic::firstOrCreate(['code' => VatRates::CHARACTERISTIC_CODE], ['name' => 'Tarifas de IVA', 'status' => Status::Active]);
    foreach (['0', '5', '19'] as $rate) {
        CharacteristicOption::firstOrCreate(['characteristic_id' => $characteristic->id, 'name' => $rate], ['status' => Status::Active]);
    }
});

/** Proveedor con vinculación administrativa activa. */
function priceProvider(array $attributes = []): Provider
{
    $provider = Provider::factory()->create($attributes);
    ProviderLinkage::factory()->create(['provider_id' => $provider->id, 'scope' => ProviderScope::Administrative, 'status' => ProviderLinkageStatus::Active]);

    return $provider;
}

/** Archivo CSV temporal con las filas dadas (la primera es el encabezado). */
function pricesCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'prices').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'precios.csv', 'text/csv', null, true);
}

it('muestra la pantalla solo con el permiso de lectura', function (): void {
    $this->actingAs(userWith('price-lists-read'))->get(route('price-lists.index'))->assertOk()->assertSee('Listas de precios');
    $this->actingAs(userWith())->get(route('price-lists.index'))->assertForbidden();
});

it('crea una lista y no permite cruzar vigencias activas del mismo proveedor', function (): void {
    $provider = priceProvider();
    PriceList::factory()->create(['provider_id' => $provider->id, 'name' => 'LISTA 2026', 'valid_from' => '2026-01-01', 'valid_to' => '2026-12-31']);

    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListFormModal::class)
        ->call('openCreate')
        ->set('form.provider_id', $provider->id)
        ->set('form.name', 'lista junio')
        ->set('form.valid_from', '2026-06-01')
        ->set('form.valid_to', '')
        ->call('save')
        ->assertHasErrors(['form.valid_from'])
        ->set('form.valid_from', '2027-01-01')
        ->call('save')
        ->assertHasNoErrors();

    expect(PriceList::where('name', 'LISTA JUNIO')->firstOrFail()->valid_to)->toBeNull();

    // Una lista inactiva sí puede cruzarse; al activarla se rechaza.
    $draft = app(SavePriceList::class)->execute(['provider_id' => $provider->id, 'name' => 'BORRADOR', 'valid_from' => '2026-03-01',
        'valid_to' => '2026-03-31', 'status' => Status::Inactive]);

    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListList::class)
        ->set('selected', [(string) $draft->id])
        ->call('toggleSelected');

    expect($draft->refresh()->status)->toBe(Status::Inactive);
});

it('da el precio vigente del artículo según la lista activa de su proveedor', function (): void {
    $provider = priceProvider();
    $article = Article::factory()->create(['preferred_provider_id' => $provider->id]);
    $withoutPrice = Article::factory()->create(['preferred_provider_id' => $provider->id]);
    $old = PriceList::factory()->create(['provider_id' => $provider->id, 'valid_from' => '2025-01-01', 'valid_to' => '2025-12-31']);
    $current = PriceList::factory()->create(['provider_id' => $provider->id, 'valid_from' => '2026-01-01', 'valid_to' => null]);
    PriceListItem::factory()->create(['price_list_id' => $old->id, 'article_id' => $article->id, 'unit_price' => 1000]);
    PriceListItem::factory()->create(['price_list_id' => $current->id, 'article_id' => $article->id, 'unit_price' => 1200, 'vat_rate' => 19]);

    $prices = PriceListItem::currentFor([$article, $withoutPrice], '2026-11-17');

    expect((float) $prices->get($article->id)->unit_price)->toBe(1200.0)
        ->and($prices->get($article->id)->priceWithVat())->toBe(1428.0)
        ->and($prices->has($withoutPrice->id))->toBeFalse()
        ->and((float) PriceListItem::currentFor([$article], '2025-06-01')->get($article->id)->unit_price)->toBe(1000.0);
});

it('agrega precios sin repetir el artículo en la lista', function (): void {
    $list = PriceList::factory()->create();
    $article = Article::factory()->create();

    $modal = Livewire::actingAs(actingAsAdmin())
        ->test(PriceListItemFormModal::class)
        ->call('rememberPriceList', $list->id)
        ->call('openCreate')
        ->set('form.article_id', $article->id)
        ->set('form.unit_price', '2500.50')
        ->set('form.vat_rate', 5)
        ->call('save')
        ->assertHasNoErrors();

    $modal->call('openCreate')
        ->set('form.article_id', $article->id)
        ->set('form.unit_price', '3000')
        ->set('form.vat_rate', 19)
        ->call('save')
        ->assertHasErrors(['form.article_id'])
        ->set('form.vat_rate', 16)
        ->call('save')
        ->assertHasErrors(['form.vat_rate' => 'in']);

    expect((float) PriceListItem::sole()->unit_price)->toBe(2500.5);
});

it('niega gestionar listas sin permiso', function (): void {
    Livewire::actingAs(userWith('price-lists-read'))
        ->test(PriceListFormModal::class)
        ->call('openCreate')
        ->assertForbidden();
});

it('duplica una lista con sus precios e inactiva', function (): void {
    $list = PriceList::factory()->create(['name' => 'LISTA 2026']);
    PriceListItem::factory()->count(3)->create(['price_list_id' => $list->id]);
    PriceListItem::factory()->create(['price_list_id' => $list->id])->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListList::class)
        ->set('selected', [(string) $list->id])
        ->call('duplicateSelected');

    $copy = PriceList::where('name', 'LISTA 2026 (COPIA)')->firstOrFail();

    expect($copy->status)->toBe(Status::Inactive)
        ->and($copy->provider_id)->toBe($list->provider_id)
        ->and($copy->items()->count())->toBe(3);
});

it('importa precios a la lista abierta y actualiza los existentes', function (): void {
    $list = PriceList::factory()->create();
    $clips = Article::factory()->create(['code' => 'ART-0001']);
    $staples = Article::factory()->create(['code' => 'ART-0002']);
    PriceListItem::factory()->create(['price_list_id' => $list->id, 'article_id' => $staples->id, 'unit_price' => 100]);

    $result = app(ImportRows::class)->execute(new PriceListItemImporter($list), pricesCsv([
        ['article_code', 'unit_price', 'vat_rate'],
        ['art-0001', '$ 1.500,50', '19%'],
        ['ART-0002', '250', '0'],
    ]));

    expect($result->errors)->toBe([])
        ->and((float) $list->items()->where('article_id', $clips->id)->value('unit_price'))->toBe(1500.5)
        ->and((float) $list->items()->where('article_id', $clips->id)->value('vat_rate'))->toBe(19.0)
        ->and((float) $list->items()->where('article_id', $staples->id)->value('unit_price'))->toBe(250.0)
        ->and($list->items()->count())->toBe(2);

    $result = app(ImportRows::class)->execute(new PriceListItemImporter($list), pricesCsv([
        ['article_code', 'unit_price', 'vat_rate'],
        ['ART-0001', '0', '19'],
        ['ART-9999', '100', '19'],
        ['ART-0002', '100', '16'],
        ['ART-0002', '100', '19'],
    ]));

    expect($result->failed())->toBeTrue()
        ->and(implode(' ', $result->errors))->toContain('Fila 2')->toContain('Fila 3')->toContain('Fila 4')->toContain('Fila 5');
});

it('interpreta el IVA como fracción y el punto de miles del precio al importar', function (): void {
    $list = PriceList::factory()->create();
    $importer = new PriceListItemImporter($list);

    expect($importer->prepare(['article_code' => 'a', 'unit_price' => '1.234', 'vat_rate' => 0.19]))
        ->toMatchArray(['unit_price' => '1234', 'vat_rate' => '19'])
        ->and($importer->prepare(['article_code' => 'a', 'unit_price' => '1234.5', 'vat_rate' => '0']))
        ->toMatchArray(['unit_price' => '1234.5', 'vat_rate' => '0'])
        ->and($importer->prepare(['article_code' => 'a', 'unit_price' => '$ 1.234.567,8', 'vat_rate' => 5]))
        ->toMatchArray(['unit_price' => '1234567.8', 'vat_rate' => '5']);
});

it('muestra en Artículos el precio vigente o Sin precio', function (): void {
    $provider = priceProvider();
    $priced = Article::factory()->create(['name' => 'CLIPS', 'preferred_provider_id' => $provider->id]);
    Article::factory()->create(['name' => 'GRAPAS', 'preferred_provider_id' => $provider->id]);
    $list = PriceList::factory()->create(['provider_id' => $provider->id, 'valid_from' => now()->startOfYear(), 'valid_to' => null]);
    app(SavePriceListItem::class)->execute($list, ['article_id' => $priced->id, 'unit_price' => 3500, 'vat_rate' => 19]);

    Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.article-index')
        ->assertSee('$ 3.500')
        ->assertSee('Sin precio');
});

it('carga la lista de precios de prueba desde DB.xlsx', function (): void {
    if (! DatabaseWorkbook::exists()) {
        $this->markTestSkipped('Falta database/DB.xlsx.');
    }

    $this->seed(CharacteristicSeeder::class);
    priceProvider(['identification' => '901098182']);
    priceProvider(['identification' => '812001561']);
    $this->seed([AdministrativeArticleSeeder::class, PriceListSeeder::class]);

    $list = PriceList::sole();

    expect($list->name)->toBe('LISTA 2026 (PRUEBAS)')
        ->and($list->status)->toBe(Status::Active)
        ->and($list->items()->count())->toBe(count(DatabaseWorkbook::rows('administrative_price_list_items')))
        ->and(fn () => app(SavePriceList::class)->execute(['name' => 'OTRA'], $list->replicate()))->toThrow(ValidationException::class);

    // Idempotente.
    $this->seed(PriceListSeeder::class);
    expect(PriceListItem::count())->toBe($list->items()->count());
});

it('toma las tarifas de IVA de Características y conserva la ya guardada', function (): void {
    $list = PriceList::factory()->create();
    $article = Article::factory()->create(['brand' => 'FABER']);
    $characteristic = Characteristic::where('code', VatRates::CHARACTERISTIC_CODE)->firstOrFail();

    // El Gobierno crea una tarifa nueva: se agrega en Características y queda disponible sin tocar el código.
    CharacteristicOption::create(['characteristic_id' => $characteristic->id, 'name' => '8', 'status' => Status::Active]);
    $item = app(SavePriceListItem::class)->execute($list, ['article_id' => $article->id, 'unit_price' => 1000, 'vat_rate' => 8]);

    expect(VatRates::options())->toBe(['0' => '0 %', '5' => '5 %', '8' => '8 %', '19' => '19 %'])
        ->and($item->priceWithVat())->toBe(1080.0);

    // Si la tarifa se inactiva, el precio guardado la conserva, pero no se usa en precios nuevos.
    CharacteristicOption::where('name', '8')->update(['status' => Status::Inactive]);

    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListItemFormModal::class)
        ->call('openEdit', $item->id)
        ->assertSet('form.vat_rate', '8')
        ->set('form.unit_price', '1100')
        ->call('save')
        ->assertHasNoErrors();

    expect(fn () => app(SavePriceListItem::class)->execute($list, ['article_id' => Article::factory()->create()->id, 'unit_price' => 500, 'vat_rate' => 8]))
        ->toThrow(ValidationException::class);

    // La marca que se muestra es la del artículo.
    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListItemList::class)
        ->call('setPriceList', $list->id)
        ->assertSee('FABER')
        ->assertSee('8 %');
});

it('no modifica los precios de una lista inactiva o eliminada', function (string $state): void {
    $list = PriceList::factory()->create();
    $item = PriceListItem::factory()->create(['price_list_id' => $list->id, 'unit_price' => 1000]);
    $state === 'inactive' ? $list->update(['status' => Status::Inactive]) : $list->delete();
    $list->refresh();
    $admin = actingAsAdmin();

    // Acción de escritura (pantalla, importación y carga): rechaza agregar y editar.
    expect(fn () => app(SavePriceListItem::class)->execute($list, ['article_id' => Article::factory()->create()->id, 'unit_price' => 500, 'vat_rate' => 19]))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(SavePriceListItem::class)->execute($list, ['unit_price' => 2000], $item))->toThrow(ValidationException::class);

    // Política: editar, eliminar y restaurar.
    expect($admin->can('update', $item))->toBeFalse()->and($admin->can('delete', $item))->toBeFalse();

    // Pantalla: aviso, sin Agregar ni importar; el modal no abre.
    Livewire::actingAs($admin)
        ->test(PriceListItemList::class)
        ->call('setPriceList', $list->id)
        ->assertSet('pricesLocked', true)
        ->assertSee($state === 'inactive' ? 'La lista está inactiva' : 'La lista está eliminada')
        ->assertDontSee('aria-label="Agregar"', false)
        ->set('selected', [(string) $item->id])
        ->call('deleteSelected')
        ->call('openImport')
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(PriceListItemFormModal::class)
        ->call('rememberPriceList', $list->id)
        ->call('openCreate')
        ->assertSet('show', false);

    expect($item->refresh()->trashed())->toBeFalse()->and((float) $item->unit_price)->toBe(1000.0);
})->with(['inactive', 'trashed']);

it('vuelve a permitir modificar los precios al activar la lista', function (): void {
    $list = PriceList::factory()->create(['status' => Status::Inactive]);
    $item = PriceListItem::factory()->create(['price_list_id' => $list->id, 'unit_price' => 1000]);

    Livewire::actingAs(actingAsAdmin())
        ->test(PriceListList::class)
        ->set('selected', [(string) $list->id])
        ->call('toggleSelected')
        ->assertDispatched('price-list-changed');

    expect($list->refresh()->pricesEditable())->toBeTrue()
        ->and((float) app(SavePriceListItem::class)->execute($list, ['unit_price' => 1500], $item)->unit_price)->toBe(1500.0);
});

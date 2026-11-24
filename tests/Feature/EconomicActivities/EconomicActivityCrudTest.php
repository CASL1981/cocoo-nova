<?php

use App\Actions\Imports\ImportRows;
use App\Enums\Status;
use App\Imports\EconomicActivityImporter;
use App\Livewire\EconomicActivities\EconomicActivityFormModal;
use App\Models\EconomicActivity;
use App\Models\ProviderVersion;
use Database\Seeders\ReferenceCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

/** Archivo CSV temporal con las filas dadas (la primera es el encabezado). */
function ciiuCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'ciiu').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'ciiu.csv', 'text/csv', null, true);
}

it('muestra la pantalla solo con el permiso de lectura', function (): void {
    EconomicActivity::factory()->create(['code' => '4645', 'description' => 'Comercio al por mayor de productos farmacéuticos']);

    $this->actingAs(userWith('economic-activities-read'))->get(route('economic-activities.index'))
        ->assertOk()->assertSee('Actividades económicas (CIIU)')->assertSee('productos farmacéuticos');

    $this->actingAs(userWith())->get(route('economic-activities.index'))->assertForbidden();
});

it('crea una actividad con código de cuatro dígitos y no lo repite', function (): void {
    Livewire::actingAs(actingAsAdmin())
        ->test(EconomicActivityFormModal::class)
        ->call('openCreate')
        ->set('form.code', '4645')
        ->set('form.description', 'Comercio al por mayor de productos farmacéuticos')
        ->call('save')
        ->assertHasNoErrors();

    expect(EconomicActivity::where('code', '4645')->firstOrFail()->status)->toBe(Status::Active);

    // Repetido (aunque esté eliminado) o con formato inválido.
    EconomicActivity::where('code', '4645')->firstOrFail()->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test(EconomicActivityFormModal::class)
        ->call('openCreate')
        ->set('form.code', '4645')
        ->set('form.description', 'Otra')
        ->call('save')
        ->assertHasErrors(['form.code' => 'unique'])
        ->set('form.code', '46A5')
        ->call('save')
        ->assertHasErrors(['form.code' => 'regex']);
});

it('niega crear sin permiso', function (): void {
    Livewire::actingAs(userWith('economic-activities-read'))
        ->test(EconomicActivityFormModal::class)
        ->call('openCreate')
        ->assertForbidden();
});

it('no cambia el código de una actividad en uso, pero sí su descripción', function (): void {
    $activity = EconomicActivity::factory()->create(['code' => '4645', 'description' => 'Comercio farmaceutico']);
    ProviderVersion::factory()->create(['economic_activity_id' => $activity->id]);

    Livewire::actingAs(actingAsAdmin())
        ->test(EconomicActivityFormModal::class)
        ->call('openEdit', $activity->id)
        ->assertSet('form.codeLocked', true)
        ->set('form.code', '4646')
        ->call('save')
        ->assertHasErrors(['form.code']);

    Livewire::actingAs(actingAsAdmin())
        ->test(EconomicActivityFormModal::class)
        ->call('openEdit', $activity->id)
        ->set('form.description', 'Comercio al por mayor de productos farmacéuticos')
        ->call('save')
        ->assertHasNoErrors();

    expect($activity->refresh()->code)->toBe('4645')
        ->and($activity->description)->toBe('Comercio al por mayor de productos farmacéuticos');
});

it('no elimina una actividad en uso y restaura las eliminadas', function (): void {
    $used = EconomicActivity::factory()->create();
    ProviderVersion::factory()->create(['employer_economic_activity_id' => $used->id]);
    $free = EconomicActivity::factory()->create();

    $page = Livewire::actingAs(actingAsAdmin())
        ->test('pages::economic-activity-index')
        ->set('selected', [(string) $used->id, (string) $free->id])
        ->call('deleteSelected');

    expect($used->refresh()->trashed())->toBeFalse()
        ->and($free->refresh()->trashed())->toBeTrue();

    $page->set('selected', [(string) $free->id])->call('restoreSelected');

    expect($free->refresh()->trashed())->toBeFalse();
});

it('inactiva y filtra el listado por código, descripción y estado', function (): void {
    $active = EconomicActivity::factory()->create(['code' => '4645', 'description' => 'Comercio al por mayor de productos farmacéuticos']);
    $inactive = EconomicActivity::factory()->create(['code' => '8121', 'description' => 'Limpieza general interior de edificios']);

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::economic-activity-index')
        ->set('selected', [(string) $inactive->id])
        ->call('toggleSelected')
        ->set('filterStatus', 'inactive')
        ->assertSee('Limpieza general')->assertDontSee('productos farmacéuticos')
        ->set('filterStatus', '')
        ->set('filterDescription', 'farmac')
        ->assertSee('productos farmacéuticos')->assertDontSee('Limpieza general');

    expect($inactive->refresh()->status)->toBe(Status::Inactive)->and($active->refresh()->status)->toBe(Status::Active);
});

it('el FO-300-01 solo ofrece y acepta CIIU activos, más el ya guardado', function (): void {
    $active = EconomicActivity::factory()->create(['code' => '4645']);
    $inactive = EconomicActivity::factory()->create(['code' => '4646', 'status' => Status::Inactive]);

    expect(EconomicActivity::query()->selectable()->pluck('id')->all())->toBe([$active->id])
        ->and(EconomicActivity::query()->selectable($inactive->id)->pluck('id')->all())->toContain($inactive->id);

    $passes = fn (int $id, ?int $keep = null) => Validator::make(['id' => $id], ['id' => [EconomicActivity::selectableRule($keep)]])->passes();

    expect($passes($active->id))->toBeTrue()
        ->and($passes($inactive->id))->toBeFalse()
        ->and($passes($inactive->id, $inactive->id))->toBeTrue();
});

it('importa actividades nuevas, completa ceros a la izquierda y actualiza las existentes', function (): void {
    $existing = EconomicActivity::factory()->create(['code' => '4645', 'description' => 'Texto viejo']);

    $result = app(ImportRows::class)->execute(new EconomicActivityImporter, ciiuCsv([
        ['code', 'description', 'status'],
        ['10', 'Asalariados', ''],
        ['4645', 'Comercio al por mayor de productos farmacéuticos', 'Inactivo'],
    ]));

    expect($result->errors)->toBe([])->and($result->created)->toBe(1)->and($result->updated)->toBe(1)
        ->and(EconomicActivity::where('code', '0010')->value('description'))->toBe('Asalariados')
        ->and($existing->refresh()->description)->toBe('Comercio al por mayor de productos farmacéuticos')
        ->and($existing->status)->toBe(Status::Inactive);
});

it('rechaza filas de importación inválidas sin guardar nada', function (): void {
    $result = app(ImportRows::class)->execute(new EconomicActivityImporter, ciiuCsv([
        ['code', 'description'],
        ['4645', 'Válida'],
        ['46455', 'Código largo'],
        ['8121', ''],
    ]));

    expect($result->failed())->toBeTrue()
        ->and(implode(' ', $result->errors))->toContain('Fila 3')->toContain('Fila 4')
        ->and(EconomicActivity::count())->toBe(0);
});

it('el seeder sobrescribe la descripción con la de la DIAN sin tocar el estado', function (): void {
    $edited = EconomicActivity::factory()->create(['code' => '4645', 'description' => 'Editada a mano', 'status' => Status::Inactive]);

    $this->seed(ReferenceCatalogSeeder::class);

    expect($edited->refresh()->description)->not->toBe('Editada a mano')
        ->and($edited->status)->toBe(Status::Inactive)
        ->and(EconomicActivity::where('code', '0010')->value('status'))->toBe(Status::Active);
});

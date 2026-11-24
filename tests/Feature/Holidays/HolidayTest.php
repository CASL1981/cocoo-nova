<?php

use App\Actions\Holidays\GenerateColombianHolidays;
use App\Actions\Imports\ImportRows;
use App\Imports\HolidayImporter;
use App\Livewire\Holidays\HolidayFormModal;
use App\Models\Holiday;
use App\Settings\CompanySettings;
use App\Support\BusinessDays;
use App\Support\ColombianHolidays;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/** Archivo CSV temporal con las filas dadas (la primera es el encabezado). */
function holidaysCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'holidays').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'festivos.csv', 'text/csv', null, true);
}

it('calcula los 18 festivos de Colombia de 2026 según la Ley 51 de 1983', function (): void {
    expect(array_keys(ColombianHolidays::for(2026)))->toBe([
        '2026-01-01', '2026-01-12', '2026-03-23', '2026-04-02', '2026-04-03', '2026-05-01',
        '2026-05-18', '2026-06-08', '2026-06-15', '2026-06-29', '2026-07-20', '2026-08-07',
        '2026-08-17', '2026-10-12', '2026-11-02', '2026-11-16', '2026-12-08', '2026-12-25',
    ])->and(ColombianHolidays::easterSunday(2025)->toDateString())->toBe('2025-04-20')
        ->and(ColombianHolidays::easterSunday(2027)->toDateString())->toBe('2027-03-28');
});

it('cuenta días hábiles sin domingos, sábados ni festivos', function (): void {
    app(GenerateColombianHolidays::class)->execute(2026);
    $days = app(BusinessDays::class);

    expect($days->isBusinessDay('2026-07-20'))->toBeFalse()          // festivo
        ->and($days->isBusinessDay('2026-09-20'))->toBeFalse()       // domingo
        ->and($days->isBusinessDay('2026-09-19'))->toBeFalse()       // sábado
        ->and($days->isBusinessDay('2026-09-21'))->toBeTrue()
        // Corte del día 20 en domingo → lunes; en festivo → día siguiente.
        ->and($days->nextBusinessDay('2026-09-20')->toDateString())->toBe('2026-09-21')
        ->and($days->nextBusinessDay('2026-07-20')->toDateString())->toBe('2026-07-21')
        ->and($days->nextBusinessDay('2026-01-20')->toDateString())->toBe('2026-01-20')
        // Semana Santa: jueves y viernes festivos, fin de semana.
        ->and($days->addBusinessDays('2026-04-01', 2)->toDateString())->toBe('2026-04-07')
        ->and($days->between('2026-04-01', '2026-04-07'))->toBe(2)
        ->and($days->between('2026-04-07', '2026-04-01'))->toBe(0);
});

it('cuenta el sábado como hábil si la empresa lo configura y omite los festivos eliminados', function (): void {
    $settings = app(CompanySettings::class);
    $settings->saturday_is_business_day = true;
    $settings->save();

    Holiday::factory()->create(['date' => '2026-09-21'])->delete();

    $days = app(BusinessDays::class);

    expect($days->isBusinessDay('2026-09-19'))->toBeTrue()
        ->and($days->isBusinessDay('2026-09-20'))->toBeFalse()
        ->and($days->isBusinessDay('2026-09-21'))->toBeTrue();
});

it('muestra la pantalla solo con el permiso de lectura', function (): void {
    Holiday::factory()->create(['date' => now()->year.'-07-20', 'name' => 'Día de la Independencia']);

    $this->actingAs(userWith('holidays-read'))->get(route('holidays.index'))
        ->assertOk()->assertSee('Festivos')->assertSee('Día de la Independencia');

    $this->actingAs(userWith())->get(route('holidays.index'))->assertForbidden();
});

it('crea un festivo y no repite la fecha', function (): void {
    Livewire::actingAs(actingAsAdmin())
        ->test(HolidayFormModal::class)
        ->call('openCreate')
        ->set('form.date', '2026-12-24')
        ->set('form.name', 'Día cívico')
        ->call('save')
        ->assertHasNoErrors();

    expect(Holiday::whereDate('date', '2026-12-24')->value('name'))->toBe('Día cívico');

    Holiday::whereDate('date', '2026-12-24')->firstOrFail()->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test(HolidayFormModal::class)
        ->call('openCreate')
        ->set('form.date', '2026-12-24')
        ->set('form.name', 'Otro')
        ->call('save')
        ->assertHasErrors(['form.date' => 'unique']);
});

it('niega crear y generar sin permiso', function (): void {
    Livewire::actingAs(userWith('holidays-read'))
        ->test(HolidayFormModal::class)
        ->call('openCreate')
        ->assertForbidden();

    Livewire::actingAs(userWith('holidays-read'))
        ->test('pages::holiday-index')
        ->call('openGenerate')
        ->assertForbidden();
});

it('genera los festivos del año sin pisar los editados ni recrear los eliminados', function (): void {
    Holiday::factory()->create(['date' => '2026-01-01', 'name' => 'Año Nuevo (editado)']);
    Holiday::factory()->create(['date' => '2026-12-25', 'name' => 'Navidad'])->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::holiday-index')
        ->call('openGenerate')
        ->set('generateYear', 2026)
        ->call('generate')
        ->assertHasNoErrors()
        ->assertSet('showGenerate', false)
        ->assertSet('filterYear', '2026');

    expect(Holiday::ofYear(2026)->count())->toBe(17)
        ->and(Holiday::whereDate('date', '2026-01-01')->value('name'))->toBe('Año Nuevo (editado)')
        ->and(Holiday::onlyTrashed()->whereDate('date', '2026-12-25')->exists())->toBeTrue()
        ->and(app(GenerateColombianHolidays::class)->execute(2026))->toBe(0);
});

it('filtra el listado por año', function (): void {
    Holiday::factory()->create(['date' => '2025-07-20', 'name' => 'Independencia 2025']);
    Holiday::factory()->create(['date' => '2026-07-20', 'name' => 'Independencia 2026']);

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::holiday-index')
        ->set('filterYear', '2025')
        ->assertSee('Independencia 2025')->assertDontSee('Independencia 2026')
        ->set('filterYear', '')
        ->assertSee('Independencia 2025')->assertSee('Independencia 2026');
});

it('importa festivos con fecha de Excel o d/m/Y y actualiza el nombre de los existentes', function (): void {
    $existing = Holiday::factory()->create(['date' => '2026-07-20', 'name' => 'Texto viejo']);

    // 46223 = 20/07/2026 como número de serie de Excel.
    $result = app(ImportRows::class)->execute(new HolidayImporter, holidaysCsv([
        ['date', 'name'],
        ['46223', 'Día de la Independencia'],
        ['24/12/2026', 'Día cívico'],
    ]));

    expect($result->errors)->toBe([])->and($result->created)->toBe(1)->and($result->updated)->toBe(1)
        ->and($existing->refresh()->name)->toBe('Día de la Independencia')
        ->and(Holiday::whereDate('date', '2026-12-24')->value('name'))->toBe('Día cívico');
});

it('rechaza filas de importación inválidas sin guardar nada', function (): void {
    $result = app(ImportRows::class)->execute(new HolidayImporter, holidaysCsv([
        ['date', 'name'],
        ['2026-12-24', 'Válido'],
        ['31/02/2026', 'Fecha imposible'],
        ['2026-12-31', ''],
    ]));

    expect($result->failed())->toBeTrue()
        ->and(implode(' ', $result->errors))->toContain('Fila 3')->toContain('Fila 4')
        ->and(Holiday::count())->toBe(0);
});

it('marca el sábado como hábil desde la pantalla de festivos solo con permiso de edición', function (): void {
    Livewire::actingAs(userWith('holidays-read'))
        ->test('pages::holiday-index')
        ->assertSee('lunes a viernes')
        ->call('setSaturdayBusinessDay', true)
        ->assertForbidden();

    Livewire::actingAs(userWith(['holidays-read', 'holidays-update']))
        ->test('pages::holiday-index')
        ->call('setSaturdayBusinessDay', true)
        ->assertSee('lunes a sábado');

    expect(app(CompanySettings::class)->refresh()->saturday_is_business_day)->toBeTrue()
        ->and(app(BusinessDays::class)->isBusinessDay('2026-09-19'))->toBeTrue();
});

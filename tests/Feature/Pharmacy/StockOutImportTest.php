<?php

use App\Actions\Imports\ImportRows;
use App\Enums\Status;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Modules\Pharmacy\App\Imports\StockOutImporter;
use Modules\Pharmacy\App\Models\StockOut;

/** Archivo CSV de agotados con los encabezados de la plantilla. */
function stockOutsCsv(array $lines): UploadedFile
{
    $header = 'generic_code,generic_name,product_name,brand,classification,circular_number,circular_date,status';

    return UploadedFile::fake()->createWithContent('agotados.csv', implode("\n", [$header, ...$lines]));
}

it('crea agotados nuevos y actualiza los existentes por código genérico', function (): void {
    $existing = StockOut::factory()->create(['generic_code' => 'G100', 'circular_number' => 'C-OLD']);

    $result = app(ImportRows::class)->execute(new StockOutImporter, stockOutsCsv([
        'G100,ACETAMINOFEN,ACETAMINOFEN 500MG,GENFAR,,C-NEW,15/09/2026,',
        'G200,IBUPROFENO,IBUPROFENO 400MG,MK,,C-200,2026-09-01,Inactivo',
    ]));

    expect($result->failed())->toBeFalse()
        ->and($result->created)->toBe(1)
        ->and($result->updated)->toBe(1);

    $existing->refresh();
    expect($existing->circular_number)->toBe('C-NEW')
        ->and($existing->circular_date->format('Y-m-d'))->toBe('2026-09-15');

    expect(StockOut::firstWhere('generic_code', 'G200')->status)->toBe(Status::Inactive);
});

it('no guarda nada si alguna fila tiene errores', function (): void {
    $result = app(ImportRows::class)->execute(new StockOutImporter, stockOutsCsv([
        'G300,GENERICO,PRODUCTO,,,C-1,2026-09-01,',
        'G301,,PRODUCTO,,,C-1,2026-09-01,',
        'G302,GENERICO,PRODUCTO,,NO EXISTE,C-1,2026-09-01,',
    ]));

    expect($result->failed())->toBeTrue()
        ->and($result->errors[0])->toStartWith('Fila 3:')
        ->and($result->errors[1])->toStartWith('Fila 4:');

    expect(StockOut::count())->toBe(0);
});

it('pasa un día inexistente al primero del mes siguiente', function (): void {
    $result = app(ImportRows::class)->execute(new StockOutImporter, stockOutsCsv([
        'G500,GENERICO,PRODUCTO,,,C-500,31/02/2026,',
    ]));

    expect($result->failed())->toBeFalse()
        ->and(StockOut::firstWhere('generic_code', 'G500')->circular_date->format('Y-m-d'))->toBe('2026-03-01');
});

it('informa la fila de un agotado nuevo al que le faltan columnas obligatorias', function (): void {
    $file = UploadedFile::fake()->createWithContent('agotados.csv', "generic_code,circular_number\nG600,C-600");

    $result = app(ImportRows::class)->execute(new StockOutImporter, $file);

    expect($result->failed())->toBeTrue()
        ->and($result->errors[0])->toStartWith('Fila 2:')->toContain('registro nuevo');
    expect(StockOut::count())->toBe(0);
});

it('con agotados repetidos del mismo código actualiza el activo', function (): void {
    $active = StockOut::factory()->create(['generic_code' => 'G700', 'status' => Status::Active, 'circular_number' => 'C-A']);
    $inactive = StockOut::factory()->create(['generic_code' => 'G700', 'status' => Status::Inactive, 'circular_number' => 'C-I']);

    $file = UploadedFile::fake()->createWithContent('agotados.csv', "generic_code,circular_number\nG700,C-NUEVA");
    $result = app(ImportRows::class)->execute(new StockOutImporter, $file);

    expect($result->failed())->toBeFalse()
        ->and($active->fresh()->circular_number)->toBe('C-NUEVA')
        ->and($inactive->fresh()->circular_number)->toBe('C-I');
});

it('encuentra el registro existente aunque la clave venga con otras mayúsculas', function (): void {
    $existing = StockOut::factory()->create(['generic_code' => 'GX10', 'circular_number' => 'C-OLD']);

    $file = UploadedFile::fake()->createWithContent('agotados.csv', "generic_code,circular_number\ngx10,C-NUEVA");
    $result = app(ImportRows::class)->execute(new StockOutImporter, $file);

    expect($result->failed())->toBeFalse()
        ->and($result->updated)->toBe(1)
        ->and($existing->fresh()->circular_number)->toBe('C-NUEVA')
        ->and($existing->fresh()->generic_code)->toBe('GX10')
        ->and(StockOut::count())->toBe(1);
});

it('importa desde el listado de agotados', function (): void {
    Livewire::actingAs(userWith(['stock-outs-read', 'stock-outs-import']))
        ->test('pharmacy::pages.stock-out-index')
        ->call('openImport')
        ->set('importFile', stockOutsCsv(['G400,LORATADINA,LORATADINA 10MG,MK,,C-400,2026-09-01,']))
        ->call('import')
        ->assertHasNoErrors()
        ->assertSet('showImport', false);

    expect(StockOut::where('generic_code', 'G400')->exists())->toBeTrue();
});

it('exige el permiso stock-outs-import', function (): void {
    Livewire::actingAs(userWith(['stock-outs-read', 'stock-outs-create']))
        ->test('pharmacy::pages.stock-out-index')
        ->call('openImport')
        ->assertForbidden();
});

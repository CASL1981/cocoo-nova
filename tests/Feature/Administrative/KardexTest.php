<?php

use App\Actions\Imports\ImportRows;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Actions\SaveArticle;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Imports\KardexOpeningBalanceImporter;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;

/** Artículo de inventario propio con saldo inicial opcional (fecha de hace 30 días). */
function stockedArticle(?int $opening = null, array $attributes = []): Article
{
    $article = Article::factory()->create(['is_stocked' => true, ...$attributes]);

    if ($opening !== null) {
        app(RegisterKardexMovement::class)->execute($article, KardexMovementType::Opening, $opening, now()->subDays(30));
    }

    return $article->refresh();
}

/** Archivo CSV temporal con las filas dadas (la primera es el encabezado). */
function kardexCsv(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'kardex').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }
    fclose($handle);

    return new UploadedFile($path, 'saldos.csv', 'text/csv', null, true);
}

it('registra entradas, salidas y ajustes con el saldo de cada línea', function (): void {
    $article = stockedArticle(100);
    $register = app(RegisterKardexMovement::class);
    $receiver = User::factory()->create();

    $register->execute($article, KardexMovementType::Exit, 47, now()->subDays(20), 'Pedido de enero', $receiver->id);
    $register->execute($article, KardexMovementType::Entry, 72, now()->subDays(10), 'Ingresan bolsas');
    $register->execute($article, KardexMovementType::Adjustment, -5, now()->subDays(10), 'Conteo físico');

    expect($article->refresh()->stock_quantity)->toBe(120)
        ->and(KardexMovement::query()->orderBy('id')->pluck('balance')->all())->toBe([100, 53, 125, 120])
        ->and(KardexMovement::query()->where('type', KardexMovementType::Exit)->value('quantity'))->toBe(-47);
});

it('aplica las reglas de fecha, saldo, quien recibe y saldo inicial', function (string $case): void {
    $article = stockedArticle(10);
    $register = app(RegisterKardexMovement::class);
    $receiver = User::factory()->create();

    match ($case) {
        'saldo negativo' => $register->execute($article, KardexMovementType::Exit, 11, now(), null, $receiver->id),
        'fecha anterior' => $register->execute($article, KardexMovementType::Entry, 5, now()->subDays(31)),
        'fecha futura' => $register->execute($article, KardexMovementType::Entry, 5, now()->addDay()),
        'salida sin quien recibe' => $register->execute($article, KardexMovementType::Exit, 1, now()),
        'ajuste sin motivo' => $register->execute($article, KardexMovementType::Adjustment, 2, now()),
        'segundo saldo inicial' => $register->execute($article, KardexMovementType::Opening, 5, now()),
        'sin inventario propio' => $register->execute(Article::factory()->create(), KardexMovementType::Opening, 5, now()),
    };
})->with(['saldo negativo', 'fecha anterior', 'fecha futura', 'salida sin quien recibe', 'ajuste sin motivo',
    'segundo saldo inicial', 'sin inventario propio'])->throws(ValidationException::class);

it('anula un movimiento con el movimiento contrario, una sola vez', function (): void {
    $article = stockedArticle(10);
    $register = app(RegisterKardexMovement::class);
    $entry = $register->execute($article, KardexMovementType::Entry, 8, now());

    $void = $register->void($entry);

    expect($void->type)->toBe(KardexMovementType::Void)
        ->and($void->quantity)->toBe(-8)
        ->and($article->refresh()->stock_quantity)->toBe(10)
        ->and(fn () => $register->void($entry->refresh()))->toThrow(ValidationException::class)
        ->and(fn () => $register->void($void))->toThrow(ValidationException::class);
});

it('muestra existencias y kardex solo con el permiso de lectura', function (): void {
    $article = stockedArticle(15, ['name' => 'CINTA TRANSPARENTE ANCHA', 'min_stock' => 20]);
    Article::factory()->create(['name' => 'ARTÍCULO DE COMPRA']);

    $this->actingAs(userWith('kardex-read'))->get(route('kardex.index'))
        ->assertOk()->assertSee('CINTA TRANSPARENTE ANCHA')->assertDontSee('ARTÍCULO DE COMPRA');
    $this->actingAs(userWith('kardex-read'))->get(route('kardex.show', $article))->assertOk()->assertSee('Por reponer');

    $this->actingAs(userWith())->get(route('kardex.index'))->assertForbidden();
});

it('filtra los artículos por reponer', function (): void {
    stockedArticle(5, ['name' => 'GRAPAS', 'min_stock' => 10]);
    stockedArticle(50, ['name' => 'CLIPS', 'min_stock' => 10]);

    Livewire::actingAs(actingAsAdmin())
        ->test('administrative::pages.kardex-index')
        ->set('filterStock', 'restock')
        ->assertSee('GRAPAS')->assertDontSee('CLIPS');
});

it('registra una salida y anula desde la pantalla según los permisos', function (): void {
    $article = stockedArticle(30);
    $receiver = User::factory()->create(['name' => 'Ana']);

    $page = Livewire::actingAs(userWith(['kardex-read', 'kardex-create']))
        ->test('administrative::pages.kardex-show', ['article' => $article])
        ->call('openMovement', 'exit')
        ->set('form.quantity', 40)
        ->call('selectUser', (string) $receiver->id)
        ->call('saveMovement')
        ->assertHasErrors(['form.quantity'])
        ->set('form.quantity', 12)
        ->call('saveMovement')
        ->assertHasNoErrors();

    $exit = KardexMovement::query()->where('type', KardexMovementType::Exit)->firstOrFail();
    expect($exit->received_by)->toBe($receiver->id)->and($article->refresh()->stock_quantity)->toBe(18);

    $page->call('voidMovement', $exit->id)->assertForbidden();

    Livewire::actingAs(userWith(['kardex-read', 'kardex-reverse']))
        ->test('administrative::pages.kardex-show', ['article' => $article])
        ->call('voidMovement', $exit->id);

    expect($article->refresh()->stock_quantity)->toBe(30);
});

it('importa saldos iniciales y rechaza los que no aplican', function (): void {
    $fresh = stockedArticle(null, ['code' => 'ART-0100']);
    stockedArticle(10, ['code' => 'ART-0101']);
    Article::factory()->create(['code' => 'ART-0102']);

    $result = app(ImportRows::class)->execute(new KardexOpeningBalanceImporter, kardexCsv([
        ['article_code', 'quantity', 'moved_on', 'observations'],
        ['ART-0101', '5', '01/01/2026', ''],
        ['ART-0102', '5', '01/01/2026', ''],
        ['art-0100', '5', '2099-01-01', ''],
    ]));

    expect($result->failed())->toBeTrue()
        ->and(implode(' ', $result->errors))->toContain('Fila 2')->toContain('Fila 3')->toContain('Fila 4');

    $result = app(ImportRows::class)->execute(new KardexOpeningBalanceImporter, kardexCsv([
        ['article_code', 'quantity', 'moved_on', 'observations'],
        ['art-0100', '159', '05/01/2026', 'Conteo de enero'],
    ]));

    expect($result->errors)->toBe([])->and($fresh->refresh()->stock_quantity)->toBe(159);
});

it('no deja de ser inventario propio un artículo con movimientos', function (): void {
    $article = stockedArticle(10);

    expect(fn () => app(SaveArticle::class)->execute(['is_stocked' => false], $article))->toThrow(ValidationException::class);
});

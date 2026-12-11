<?php

use App\Models\ProcessSubstitution;
use App\Models\User;
use Database\Seeders\DatabaseWorkbook;
use Modules\Administrative\App\Models\Requisition;

/*
 * Ajustes de la revisión de migraciones, factories y seeders (2026-12-10).
 */

it('lee las fechas de DB.xlsx en serie de Excel, AAAA-MM-DD y DD/MM/AAAA', function (): void {
    expect(DatabaseWorkbook::date(46023))->toBe('2026-01-01')
        ->and(DatabaseWorkbook::date('2026-03-15'))->toBe('2026-03-15')
        ->and(DatabaseWorkbook::date('05/01/2026'))->toBe('2026-01-05')
        ->and(DatabaseWorkbook::date('5/1/2026'))->toBe('2026-01-05')
        ->and(DatabaseWorkbook::date(''))->toBeNull();

    expect(fn () => DatabaseWorkbook::date('31/02/2026'))->toThrow(RuntimeException::class, 'Fecha no válida');
});

it('un usuario de fábrica no recibe un rol al azar', function (): void {
    expect(User::factory()->create()->role_id)->toBeNull();
});

it('un reemplazo de fábrica está vigente hoy', function (): void {
    $substitution = ProcessSubstitution::factory()->create();

    expect(ProcessSubstitution::query()->whereKey($substitution->id)->activeOn()->exists())->toBeTrue()
        ->and(ProcessSubstitution::query()->whereKey(ProcessSubstitution::factory()->expired()->create()->id)->activeOn()->exists())->toBeFalse();
});

it('dos requisiciones de fábrica comparten el período del mes', function (): void {
    $first = Requisition::factory()->create();
    $second = Requisition::factory()->create();

    expect($second->period_id)->toBe($first->period_id);
});

<?php

use App\Models\User;
use Database\Seeders\DatabaseWorkbook;
use Database\Seeders\ProcessSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ServicePointSeeder;
use Database\Seeders\UserSeeder;
use Modules\HumanResources\Database\Seeders\PositionSeeder;

// Usa los datos reales de database/DB.xlsx (fuera de git): sin el archivo se omite.
beforeEach(function (): void {
    if (! DatabaseWorkbook::exists()) {
        $this->markTestSkipped('Falta database/DB.xlsx.');
    }

    // Roles de RoleSeeder y cargos de PositionSeeder: la hoja users los referencia por nombre.
    $this->seed([RoleSeeder::class, ServicePointSeeder::class, ProcessSeeder::class, PositionSeeder::class]);
});

// Los valores esperados se leen de la misma hoja (el repositorio es público: ningún dato real va en la prueba).
it('siembra los usuarios de la hoja users con su proceso, sede y rol', function (): void {
    $this->seed(UserSeeder::class);

    $rows = collect(DatabaseWorkbook::rows(UserSeeder::SHEET));
    expect(User::count())->toBe($rows->count());

    // Una fila con proceso, sede y rol: el usuario queda con lo que dice la hoja.
    $row = $rows->first(fn (array $row) => filled($row['process'] ?? null) && filled($row['service_point_code'] ?? null) && filled($row['role'] ?? null));
    $user = User::with(['process', 'servicePoint'])->where('email', $row['email'])->firstOrFail();
    expect($user->process->name)->toBe((string) $row['process'])
        ->and($user->servicePoint->code)->toBe((string) $row['service_point_code'])
        ->and($user->hasRole((string) $row['role']))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue();

    expect(User::query()->whereHas('roles', fn ($query) => $query->where('name', 'Administrador'))->exists())->toBeTrue();
});

it('es idempotente: actualiza los datos por correo sin duplicar ni cambiar la clave', function (): void {
    $this->seed(UserSeeder::class);

    $row = collect(DatabaseWorkbook::rows(UserSeeder::SHEET))->first(fn (array $row) => filled($row['identification'] ?? null));
    User::where('email', $row['email'])->update(['name' => 'NOMBRE CAMBIADO', 'identification' => '1']);
    $password = User::where('email', $row['email'])->value('password');

    $this->seed(UserSeeder::class);

    $user = User::where('email', $row['email'])->firstOrFail();
    expect(User::count())->toBe(count(DatabaseWorkbook::rows(UserSeeder::SHEET)))
        ->and($user->name)->not->toBe('NOMBRE CAMBIADO')
        ->and($user->identification)->toBe((string) $row['identification'])
        ->and($user->password)->toBe($password);
});

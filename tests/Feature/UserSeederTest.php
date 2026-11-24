<?php

use App\Models\ServicePoint;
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

it('siembra los usuarios de la hoja users con su proceso, sede y rol', function (): void {
    $this->seed(UserSeeder::class);

    expect(User::count())->toBe(count(DatabaseWorkbook::rows(UserSeeder::SHEET)));

    // El rol esperado es el que diga la hoja (lo administra el usuario en DB.xlsx).
    $row = collect(DatabaseWorkbook::rows(UserSeeder::SHEET))->firstWhere('email', 'farmacia17valencia@coodescor.org.co');
    $pharmacy = User::with(['process', 'servicePoint'])->where('email', 'farmacia17valencia@coodescor.org.co')->first();
    expect($pharmacy->process->name)->toBe('Logística y Operaciones')
        ->and($pharmacy->servicePoint->code)->toBe('1100')
        ->and($pharmacy->hasRole((string) $row['role']))->toBeTrue()
        ->and($pharmacy->can_request_supplies)->toBeTrue()
        ->and($pharmacy->must_change_password)->toBeTrue();

    $admin = User::with('servicePoint')->where('email', 'sistemas@coodescor.org.co')->first();
    expect($admin->hasRole('Administrador'))->toBeTrue()
        ->and($admin->servicePoint->code)->toBe(ServicePoint::HEADQUARTERS_CODE);
});

it('es idempotente: actualiza los datos por correo sin duplicar ni cambiar la clave', function (): void {
    $this->seed(UserSeeder::class);
    User::where('email', 'sistemas@coodescor.org.co')->update(['name' => 'ROSANA', 'identification' => '1']);
    $password = User::where('email', 'sistemas@coodescor.org.co')->value('password');

    $this->seed(UserSeeder::class);

    $user = User::where('email', 'sistemas@coodescor.org.co')->first();
    expect(User::count())->toBe(count(DatabaseWorkbook::rows(UserSeeder::SHEET)))
        ->and($user->fullName())->toBe('CARLOS CARVAJAL')
        ->and($user->identification)->toBe('78032495')
        ->and($user->password)->toBe($password);
});

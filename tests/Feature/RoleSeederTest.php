<?php

use App\Models\Role;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleSeeder;

it('crea los roles de la organización con sus permisos', function (): void {
    $this->seed(RoleSeeder::class);

    expect(Role::pluck('name')->all())->toEqualCanonicalizing(array_keys(RoleSeeder::ROLES));

    $permissions = fn (string $role): array => Role::findByName($role)->permissions->pluck('name')->sort()->values()->all();
    $all = collect(PermissionCatalog::MODULES)->keys()->flatMap(fn (string $module) => PermissionCatalog::allForModule($module));

    expect($permissions('Administrador'))->toHaveCount($all->count())
        ->and($permissions('Director de servicio farmacéutico'))->toBe(['pendings-create', 'pendings-delete', 'pendings-read', 'pendings-update'])
        ->and($permissions('Auxiliar de servicio farmacéutico'))->toBe($permissions('Director de servicio farmacéutico'))
        ->and($permissions('Analista de servicio farmacéutico'))->toContain('inventory-balances-process', 'new-products-reverse', 'stock-outs-import')
        ->not->toContain('supply-periods-read')
        ->and($permissions('Analista de contratación'))->toBe(['administrative-providers-read', 'commercial-providers-read', 'customers-read'])
        ->and($permissions('Coordinador SSTSG'))->toBe($permissions('Analista de contratación'))
        ->and($permissions('Auxiliar Administrativo'))->toHaveCount(count(PermissionCatalog::GROUPS['Administrativo']) * count(PermissionCatalog::ACTIONS))
        ->toContain('supply-periods-process', 'kardex-reverse', 'administrative-providers-update')
        ->not->toContain('pendings-read', 'commercial-providers-read')
        ->and($permissions('Secretaria'))->toBe($permissions('Auxiliar Administrativo'));
});

it('es idempotente y deja los permisos exactamente como se definen', function (): void {
    $this->seed(RoleSeeder::class);
    Role::findByName('Coordinador SSTSG')->givePermissionTo('users-delete');

    $this->seed(RoleSeeder::class);

    expect(Role::count())->toBe(count(RoleSeeder::ROLES))
        ->and(Role::findByName('Coordinador SSTSG')->hasPermissionTo('users-delete'))->toBeFalse();
});

<?php

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Livewire\Users\UserFormModal;
use App\Models\Process;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\Employee;

it('filtra usuarios por búsqueda', function () {
    User::factory()->create(['name' => 'Demo Admin']);
    User::factory()->create(['name' => 'John User']);

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::user-index')
        ->set('filterName', 'Demo')
        ->assertSee('Demo Admin')
        ->assertDontSee('John User');
});

/** Empleado ficticio activo con el que se crea el usuario (todo usuario es un empleado, 2026-12-16). */
function userEmployee(array $attributes = []): Employee
{
    return Employee::factory()->create([
        'identification' => '1020304050', 'first_name' => 'ANA', 'last_name' => 'RUIZ', 'email' => 'ana@example.com', ...$attributes,
    ]);
}

it('crea el usuario con los datos de su empleado', function () {
    $role = Role::factory()->create();
    $employee = userEmployee();

    $component = Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openCreate');

    // 'form.password' y 'form.password_confirmation' ya no son campos: la clave se genera sola en SaveUser.
    $component->call('save')->assertHasErrors(['form.identification', 'form.role_id']);

    $component->set('form.identification', '1020304050')
        ->assertSee('ANA')
        ->assertSee($employee->position->name)
        ->set('form.role_id', (string) $role->id)
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'ana@example.com')->firstOrFail();

    expect($user->role_id)->toBe($role->id)
        ->and($user->name)->toBe('ANA')
        ->and($user->lastname)->toBe('RUIZ')
        ->and($user->process_id)->toBe($employee->position->process_id)
        ->and($user->service_point_id)->toBe($employee->service_point_id)
        ->and($user->must_change_password)->toBeTrue()
        ->and($employee->fresh()->user_id)->toBe($user->id);
});

it('no crea el usuario sin empleado, con el empleado retirado o ya enlazado', function () {
    $role = Role::factory()->create();
    $component = fn (string $identification) => Livewire::actingAs(actingAsAdmin())->test(UserFormModal::class)->call('openCreate')
        ->set('form.identification', $identification)->set('form.role_id', (string) $role->id)->call('save');

    $component('999888777')->assertHasErrors('form.identification')->assertSee('regístralo primero');

    userEmployee(['identification' => '111222333', 'email' => 'retirado@example.com'])->update(['status' => Status::Inactive]);
    $component('111222333')->assertHasErrors('form.identification')->assertSee('retirado');

    Employee::factory()->forUser(User::factory()->create(['identification' => '444555666']))->create();
    $component('444555666')->assertHasErrors('form.identification');

    expect(User::where('identification', '999888777')->exists())->toBeFalse();
});

it('exige seleccionar un rol', function () {
    userEmployee();

    Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->set('form.identification', '1020304050')
        ->call('save')
        ->assertHasErrors(['form.role_id']);
});

it('sincroniza el rol seleccionado con laravel-permission', function () {
    $role = Role::factory()->create(['name' => 'Administrador']);
    userEmployee();

    Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->set('form.identification', '1020304050')
        ->set('form.role_id', (string) $role->id)
        ->call('save');

    $user = User::where('email', 'ana@example.com')->first();

    expect($user->role_id)->toBe($role->id)
        ->and($user->hasRole('Administrador'))->toBeTrue();
});

it('bloquea la creación de usuarios sin el permiso users-create', function () {
    $role = Role::factory()->create();
    $role->syncPermissions(['users-read']); // tiene lectura, pero no 'users-create'

    $limitedUser = User::factory()->create(['role_id' => $role->id]);
    $limitedUser->assignRole($role);

    Livewire::actingAs($limitedUser)
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->assertForbidden();
});

it('permite abrir el modal de creación con el permiso users-create', function () {
    $role = Role::factory()->create();
    $role->syncPermissions(['users-create']);

    $user = User::factory()->create(['role_id' => $role->id]);
    $user->assignRole($role);

    Livewire::actingAs($user)
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->assertOk()
        ->assertSet('show', true);
});

it('exporta el listado de usuarios a excel', function () {
    User::factory()->count(2)->create();

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::user-index')
        ->call('export', 'xlsx')
        ->assertFileDownloaded();
});

it('no activa un usuario cuyo empleado está retirado', function () {
    $user = User::factory()->create(['role_id' => Role::factory()->create()->id, 'status' => UserStatus::Inactive]);
    Employee::factory()->forUser($user)->inactive()->create();

    Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openEdit', $user->id)
        ->set('form.status', 'active')
        ->call('save')
        ->assertHasErrors('form.status');
});

it('habilita la solicitud de suministros con el proceso del cargo y la sede del empleado', function () {
    $employee = userEmployee();

    Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->set('form.identification', '1020304050')
        ->set('form.role_id', (string) Role::factory()->create()->id)
        ->set('form.can_request_supplies', '1')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'ana@example.com')->first();

    expect($user->process_id)->toBe($employee->position->process_id)
        ->and($user->can_request_supplies)->toBeTrue();
});

it('habilita en lote la solicitud de suministros solo a usuarios con proceso y sede', function () {
    $ready = User::factory()->create();
    $withoutProcess = User::factory()->create(['process_id' => null]);

    Livewire::actingAs(userWith(['users-read', 'users-update']))
        ->test('pages::user-index')
        ->set('selected', [(string) $ready->id, (string) $withoutProcess->id])
        ->call('setSupplyRequests', true);

    expect($ready->fresh()->can_request_supplies)->toBeTrue()
        ->and($withoutProcess->fresh()->can_request_supplies)->toBeFalse();
});

it('no cambia la solicitud de suministros sin permiso de edición', function () {
    $user = User::factory()->create();

    Livewire::actingAs(userWith('users-read'))
        ->test('pages::user-index')
        ->set('selected', [(string) $user->id])
        ->call('setSupplyRequests', true);

    expect($user->fresh()->can_request_supplies)->toBeFalse();
});

it('filtra usuarios por proceso', function () {
    $process = Process::factory()->create();
    User::factory()->create(['name' => 'Integrante Proceso', 'process_id' => $process->id]);
    User::factory()->create(['name' => 'Otro Usuario']);

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::user-index')
        ->set('filterProcessId', (string) $process->id)
        ->assertSee('Integrante Proceso')
        ->assertDontSee('Otro Usuario');
});

it('restaura usuarios eliminados con permiso de reversar', function () {
    $user = User::factory()->create();
    $user->delete();

    Livewire::actingAs(userWith(['users-read', 'users-reverse']))
        ->test('pages::user-index')
        ->set('selected', [(string) $user->id])
        ->call('restoreSelected');

    expect($user->fresh()->trashed())->toBeFalse();
});

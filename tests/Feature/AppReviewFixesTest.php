<?php

use App\Enums\MailNotification;
use App\Enums\UserStatus;
use App\Livewire\Users\UserFormModal;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\Role;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
 * Ajustes de la revisión del código transversal de app/ (2026-12-10).
 */

it('editar un usuario desde Usuarios conserva su foto de perfil', function (): void {
    $user = User::factory()->create(['profile_photo_path' => 'profile-photos/ana.jpg', 'role_id' => Role::factory()->create()->id]);

    Livewire::actingAs(actingAsAdmin())
        ->test(UserFormModal::class)
        ->call('openEdit', $user->id)
        ->set('form.can_request_supplies', '1')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh())->can_request_supplies->toBeTrue()->profile_photo_path->toBe('profile-photos/ana.jpg');
});

it('un director inactivo no aprueba ni se muestra como aprobador', function (): void {
    $director = User::factory()->create(['status' => UserStatus::Inactive]);
    $process = Process::factory()->create(['director_id' => $director->id]);

    expect($process->isApprover($director))->toBeFalse()
        ->and($process->approverNames())->toBe([])
        ->and($process->approverIds())->toBe([]);
});

it('no elimina un rol si un usuario eliminado lo tiene asignado', function (): void {
    $role = Role::factory()->create();
    User::factory()->create(['role_id' => $role->id])->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::role-index')
        ->call('delete', $role->id)
        ->assertForbidden();

    expect(Role::whereKey($role->id)->exists())->toBeTrue();
});

it('busca usuarios por nombre y apellido juntos', function (): void {
    User::factory()->create(['name' => 'Carlos', 'lastname' => 'Sánchez']);
    User::factory()->create(['name' => 'Carlos', 'lastname' => 'Pérez']);

    expect(User::query()->search('carlos sánchez')->pluck('lastname')->all())->toBe(['Sánchez']);
});

it('ordena los usuarios por el nombre de la sede y las sedes por código numérico', function (): void {
    $zeta = ServicePoint::factory()->create(['name' => 'ZETA', 'code' => '2']);
    $alfa = ServicePoint::factory()->create(['name' => 'ALFA', 'code' => '1000']);
    User::factory()->create(['service_point_id' => $zeta->id, 'name' => 'De Zeta']);
    User::factory()->create(['service_point_id' => $alfa->id, 'name' => 'De Alfa']);

    $names = Livewire::actingAs(actingAsAdmin())
        ->test('pages::user-index')
        ->set('filterServicePointId', '')
        ->call('sort', 'service_point_id')
        ->instance()->users->pluck('name')->all();

    expect(array_search('De Alfa', $names, true))->toBeLessThan(array_search('De Zeta', $names, true));

    $codes = Livewire::actingAs(actingAsAdmin())->test('pages::service-point-index')
        ->instance()->servicePoints->pluck('code')->all();
    expect(array_search('2', $codes, true))->toBeLessThan(array_search('1000', $codes, true));
});

it('rechaza un formato de exportación no permitido en Sedes', function (): void {
    Livewire::actingAs(actingAsAdmin())
        ->test('pages::service-point-index')
        ->call('export', 'php')
        ->assertStatus(404);
});

it('el cambio obligatorio de contraseña no acepta la clave temporal', function (): void {
    $user = User::factory()->create(['password' => Hash::make('Temporal-2026!')]);
    $user->forceFill(['must_change_password' => true])->save();

    Livewire::actingAs($user)
        ->test('pages::force-password-change')
        ->set('password', 'Temporal-2026!')
        ->set('password_confirmation', 'Temporal-2026!')
        ->call('save')
        ->assertHasErrors('password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('cambiar la contraseña en Seguridad quita la marca de clave temporal', function (): void {
    $user = User::factory()->create(['password' => Hash::make('Actual-2026!')]);
    $user->forceFill(['must_change_password' => true])->save();

    Livewire::actingAs($user)
        ->test('pages::settings.security')
        ->set('current_password', 'Actual-2026!')
        ->set('password', 'Nueva-Clave-2026!')
        ->set('password_confirmation', 'Nueva-Clave-2026!')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect($user->fresh()->must_change_password)->toBeFalse();
});

it('limita las consultas de códigos de firma por minuto', function (): void {
    $user = User::factory()->create();
    RateLimiter::clear('signature-verify:'.$user->id);

    $page = Livewire::actingAs($user)->test('pages::signature-verify');

    foreach (range(1, 10) as $attempt) {
        $page->set('code', 'AAAA-BBB'.($attempt % 10))->call('verify')->assertHasNoErrors();
    }

    $page->set('code', 'AAAA-CCCC')->call('verify')->assertHasErrors('code');
});

it('el aviso de revisión vencida al director es obligatorio', function (): void {
    expect(MailNotification::RequisitionReviewExpired->isMandatory())->toBeTrue();
});

it('no elimina un proceso en uso ni los que el sistema usa por nombre', function (): void {
    $withSubstitution = Process::factory()->create();
    ProcessSubstitution::factory()->create(['process_id' => $withSubstitution->id]);
    $reserved = Process::query()->where('name', Process::GENERAL_MANAGEMENT)->first() ?? Process::factory()->create(['name' => Process::GENERAL_MANAGEMENT]);
    $free = Process::factory()->create();

    expect($withSubstitution->usageReason())->toContain('reemplazos')
        ->and($reserved->usageReason())->toContain('nombre')
        ->and($free->usageReason())->toBeNull();

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::process-index')
        ->set('selected', [(string) $withSubstitution->id, (string) $free->id])
        ->call('deleteSelected');

    expect($withSubstitution->fresh()->trashed())->toBeFalse()
        ->and($free->fresh()->trashed())->toBeTrue();
});

it('no elimina una sede en uso e informa el motivo', function (): void {
    $point = ServicePoint::factory()->create(['code' => '7777']);
    User::factory()->create(['pending_service_point_id' => $point->id])->delete();

    Livewire::actingAs(actingAsAdmin())
        ->test('pages::service-point-index')
        ->call('delete', $point->id)
        ->assertDispatched('toast', type: 'error');

    expect($point->fresh()->trashed())->toBeFalse();
});

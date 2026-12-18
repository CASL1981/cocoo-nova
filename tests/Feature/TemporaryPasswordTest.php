<?php

use App\Livewire\Users\UserFormModal;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Users\TemporaryPasswordAssigned;
use App\Notifications\Users\UserCreatedConfirmation;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\Employee;

it('asigna clave temporal y notifica al crear un usuario', function () {
    Notification::fake();

    $admin = actingAsAdmin();
    $role = Role::factory()->create();
    Employee::factory()->create(['identification' => '1020304050', 'email' => 'ana@example.com']);

    Livewire::actingAs($admin)
        ->test(UserFormModal::class)
        ->call('openCreate')
        ->set('form.identification', '1020304050')
        ->set('form.role_id', (string) $role->id)
        ->call('save')
        ->assertHasNoErrors();

    $newUser = User::where('email', 'ana@example.com')->first();

    expect($newUser->must_change_password)->toBeTrue();

    Notification::assertSentTo($newUser, TemporaryPasswordAssigned::class);
    Notification::assertSentTo($admin, UserCreatedConfirmation::class);
});

it('obliga a cambiar la clave temporal antes de acceder a otras pantallas', function () {
    $role = Role::factory()->create();
    $role->syncPermissions(['users-read']);

    $user = User::factory()->create(['role_id' => $role->id, 'must_change_password' => true]);
    $user->assignRole($role);

    $this->actingAs($user)->get(route('users.index'))
        ->assertRedirect(route('password.force-change'));
});

it('permite cambiar la contraseña y libera el acceso', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    Livewire::actingAs($user)
        ->test('pages::force-password-change')
        ->set('password', 'Str0ng-Passw0rd!')
        ->set('password_confirmation', 'Str0ng-Passw0rd!')
        ->call('save');

    expect($user->fresh()->must_change_password)->toBeFalse();
});

it('exige 8 caracteres, mayúscula, minúscula, número y carácter especial', function (string $password, string $message) {
    $user = User::factory()->create(['must_change_password' => true]);

    Livewire::actingAs($user)
        ->test('pages::force-password-change')
        ->set('password', $password)
        ->set('password_confirmation', $password)
        ->call('save')
        ->assertHasErrors('password')
        ->assertSee($message);

    expect($user->fresh()->must_change_password)->toBeTrue();
})->with([
    'corta' => ['Ab1!xyz', 'al menos 8 caracteres'],
    'sin mayúscula' => ['abcdef1!', 'una letra mayúscula y una minúscula'],
    'sin minúscula' => ['ABCDEF1!', 'una letra mayúscula y una minúscula'],
    'sin número' => ['Abcdefg!', 'al menos un número'],
    'sin carácter especial' => ['Abcdefg1', 'al menos un carácter especial'],
]);

it('muestra la lista de requisitos de la contraseña', function () {
    $user = User::factory()->create(['must_change_password' => true]);

    Livewire::actingAs($user)->test('pages::force-password-change')
        ->assertSeeHtml('id="password-requirements"')
        ->assertSee(['Mínimo 8 caracteres', 'Una letra mayúscula', 'Una letra minúscula', 'Un número', 'Un carácter especial']);
});

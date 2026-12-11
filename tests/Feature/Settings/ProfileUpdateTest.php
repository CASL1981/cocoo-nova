<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get(route('profile.edit'))->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email_verified_at)->not->toBeNull();
});

it('no permite que el usuario cambie su propio correo', function () {
    $user = User::factory()->create(['email' => 'original@example.com']);

    $this->actingAs($user);

    expect(fn () => Livewire::test('pages::settings.profile')->set('email', 'otro@example.com'))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect($user->refresh()->email)->toBe('original@example.com');
});

it('un usuario inactivo o con clave temporal no entra a Mi cuenta', function () {
    $temporary = User::factory()->create();
    $temporary->forceFill(['must_change_password' => true])->save();

    $this->actingAs($temporary)->get(route('profile.edit'))->assertRedirect(route('password.force-change'));
});

it('permite al usuario autenticado subir una foto de perfil', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('photo', UploadedFile::fake()->image('avatar.jpg'))
        ->call('updateProfilePhoto')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->profile_photo_path)->not->toBeNull();

    Storage::disk('public')
        ->assertExists($user->profile_photo_path);
});

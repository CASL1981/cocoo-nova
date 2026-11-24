<?php

use App\Models\User;
use App\Support\DashboardShortcuts;
use Livewire\Livewire;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});
test('el inicio muestra solo los accesos directos que el usuario puede abrir', function () {
    $this->actingAs(userWith(['supply-articles-read', 'kardex-read']))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('id="shortcut-supply-articles"', false)
        ->assertSee('id="shortcut-kardex"', false)
        ->assertSee('id="shortcut-guide"', false)
        ->assertDontSee('id="shortcut-price-lists"', false)
        ->assertDontSee('id="shortcut-users"', false)
        // El contenido de demostración de la plantilla quedó comentado.
        ->assertDontSee('Quick Insights');
});

test('el orden de los accesos sigue la configuración y omite los no autorizados', function () {
    // Antes que el administrador: la factory asigna a los usuarios nuevos el rol que ya exista.
    $withoutPermissions = array_column(DashboardShortcuts::for(userWith()), 'key');
    $keys = array_column(DashboardShortcuts::for(actingAsAdmin()), 'key');

    expect($keys)->toBe(array_values(array_intersect(DashboardShortcuts::DEFAULT_KEYS, $keys)))
        ->and($keys)->toContain('supply-articles', 'users', 'guide')
        ->and($withoutPermissions)->toBe(['guide']);
});

test('cada usuario elige y ordena sus accesos en la pestaña Accesos directos', function () {
    $this->actingAs(userWith())->get(route('shortcuts.edit'))->assertOk()->assertSee('Accesos directos');

    $user = userWith(['supply-articles-read', 'kardex-read', 'price-lists-read']);

    Livewire::actingAs($user)
        ->test('pages::settings.shortcuts')
        ->assertSet('shortcuts', ['supply-articles', 'kardex', 'price-lists', 'guide'])
        ->call('removeShortcut', 'kardex')
        ->call('moveShortcut', 'guide', -1)
        ->set('newShortcut', 'holidays')   // Sin permiso: no se agrega.
        ->call('addShortcut')
        ->set('newShortcut', 'kardex')
        ->call('addShortcut')
        ->assertSet('shortcuts', ['supply-articles', 'guide', 'price-lists', 'kardex'])
        ->call('saveShortcuts')
        ->assertHasNoErrors()
        ->assertDispatched('shortcuts-updated');

    expect($user->refresh()->dashboard_shortcuts)->toBe(['supply-articles', 'guide', 'price-lists', 'kardex']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertSeeInOrder(['id="shortcut-supply-articles"', 'id="shortcut-guide"', 'id="shortcut-price-lists"', 'id="shortcut-kardex"'], false);

    // Restaurar vuelve a la selección predeterminada.
    Livewire::actingAs($user)->test('pages::settings.shortcuts')->call('resetShortcuts');
    expect($user->refresh()->dashboard_shortcuts)->toBeNull();
});

test('no guarda accesos a pantallas sin permiso y oculta los que perdieron el permiso', function () {
    $user = userWith(['kardex-read', 'price-lists-read']);

    Livewire::actingAs($user)
        ->test('pages::settings.shortcuts')
        ->set('shortcuts', ['kardex', 'users'])
        ->call('saveShortcuts')
        ->assertHasErrors(['shortcuts']);

    DashboardShortcuts::save($user, ['price-lists', 'kardex']);
    $user->revokePermissionTo('price-lists-read');

    $this->actingAs($user->refresh())->get(route('dashboard'))
        ->assertSee('id="shortcut-kardex"', false)
        ->assertDontSee('id="shortcut-price-lists"', false);
});

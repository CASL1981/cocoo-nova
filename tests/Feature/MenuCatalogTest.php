<?php

use App\Support\MenuCatalog;
use Illuminate\Support\Facades\Route;

/**
 * Rutas enlazadas en los menús escritos a mano (navbar y sidebar).
 *
 * @return list<string>
 */
function menuLinkedRoutes(): array
{
    $routes = [];

    foreach (['navbar', 'sidebar'] as $partial) {
        $html = file_get_contents(resource_path("views/layouts/partials/{$partial}.blade.php"));
        preg_match_all("/route\\('([a-z0-9.-]+)'/", (string) $html, $matches);
        $routes = [...$routes, ...$matches[1]];
    }

    // Cerrar sesión es una acción, no una pantalla.
    return array_values(array_diff(array_unique($routes), ['logout']));
}

it('apunta solo a rutas que existen', function (): void {
    foreach (MenuCatalog::ITEMS as $key => $item) {
        expect(Route::has($item['route']))->toBeTrue("La entrada {$key} usa la ruta inexistente {$item['route']}.");
    }
});

it('incluye todas las pantallas enlazadas en los menús', function (): void {
    $catalogRoutes = array_column(MenuCatalog::ITEMS, 'route');

    foreach (menuLinkedRoutes() as $route) {
        expect(in_array($route, $catalogRoutes, true))
            ->toBeTrue("La ruta {$route} está en el menú pero no en MenuCatalog: agrégala para que aparezca en el buscador.");
    }
});

it('muestra solo las pantallas que el usuario puede abrir', function (): void {
    $labels = fn (array $items): array => array_map(fn (array $item): string => implode(' › ', [...$item['path'], $item['label']]), $items);

    $limited = $labels(MenuCatalog::visibleTo(userWith('administrative-providers-read')));

    expect($limited)->toContain('Administrativo › Proveedores', 'Mi cuenta › Perfil', 'Ayuda › Guía de usuario')
        ->not->toContain('Compras › Proveedores', 'Farmacia › Pendientes', 'Utilidades › Procesos');

    // El administrador ve todo salvo lo que además exige trabajar en Oficina Principal, Mis requisiciones
    // (estar habilitado para pedir, can_request_supplies) y Revisar requisiciones (ser director o reemplazo).
    $all = $labels(array_values(MenuCatalog::ITEMS));
    expect(array_values(array_diff($all, $labels(MenuCatalog::visibleTo(actingAsAdmin())))))
        ->toBe(['Farmacia › Productos nuevos › Gestión', 'Administrativo › Mis requisiciones', 'Administrativo › Revisar requisiciones']);
});

it('dibuja el buscador en la barra superior con las pantallas del usuario', function (): void {
    $this->actingAs(userWith('administrative-providers-read'))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('menuSearch(', false)
        ->assertSee(route('administrative-providers.index'), false)
        ->assertDontSee(route('commercial-providers.index'), false);
});

<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Accesos directos de la pantalla de Inicio: cajas con ícono hacia las pantallas del sistema.
 *
 * Salen del catálogo del buscador de menús (MenuCatalog), con sus mismos íconos y el mismo filtro de
 * permisos. Cada usuario elige los suyos y su orden en el perfil (users.dashboard_shortcuts, decisión
 * del usuario del 2026-11-18); sin elección propia se usa DEFAULT_KEYS. Un acceso guardado cuya
 * pantalla el usuario ya no puede abrir simplemente no se muestra.
 */
final class DashboardShortcuts
{
    /**
     * Selección predeterminada (users.dashboard_shortcuts = null): 15 claves de MenuCatalog::ITEMS, en el
     * orden en que se muestran. Cubre las pantallas más usadas por área; cada usuario solo ve las que su
     * permiso le deja abrir (ej. un auxiliar de farmacia ve Pendientes, Agotados… y la Guía).
     */
    public const DEFAULT_KEYS = [
        // Administrativo
        'my-requisitions', 'supply-articles', 'kardex', 'price-lists', 'administrative-providers',
        // Compras
        'products', 'commercial-providers',
        // Farmacia
        'pendings', 'stock-outs', 'new-products', 'inventory-balances-assignment', 'pending-items',
        // Administración
        'users', 'roles',
        // Ayuda
        'guide',
    ];

    /** Pantallas que no se ofrecen como acceso directo (Inicio es la propia pantalla). */
    private const EXCLUDED_KEYS = ['dashboard'];

    /**
     * Máximo de accesos por usuario, para que Inicio siga siendo una vista rápida. Se cuenta después de
     * quitar repetidos (ej. 25 claves distintas se rechazan; 24 se guardan).
     */
    public const MAX = 24;

    /**
     * Accesos del usuario que puede abrir, en su orden. Toma las claves elegidas (o DEFAULT_KEYS) y descarta
     * las que ya no están disponibles (permiso perdido, pantalla retirada del catálogo o ruta inexistente),
     * sin modificar lo guardado: si recupera el permiso, el acceso vuelve a aparecer.
     *
     * @return list<array{key: string, label: string, path: list<string>, url: string, icon: string, keywords: list<string>}>
     */
    public static function for(User $user): array
    {
        $available = collect(self::available($user))->keyBy('key');

        return array_values(array_filter(array_map(fn (string $key) => $available->get($key), self::selectedKeys($user))));
    }

    /**
     * Claves elegidas por el usuario, o las predeterminadas si no ha elegido (null). Una lista vacía
     * guardada significa "sin accesos" y no vuelve a las predeterminadas.
     *
     * @return list<string>
     */
    public static function selectedKeys(User $user): array
    {
        return $user->dashboard_shortcuts ?? self::DEFAULT_KEYS;
    }

    /**
     * Pantallas que el usuario puede elegir como acceso directo (las del buscador que puede abrir), menos
     * las de EXCLUDED_KEYS.
     *
     * @return list<array{key: string, label: string, path: list<string>, url: string, icon: string, keywords: list<string>}>
     */
    public static function available(User $user): array
    {
        return array_values(array_filter(MenuCatalog::visibleTo($user), fn (array $item) => ! in_array($item['key'], self::EXCLUDED_KEYS, true)));
    }

    /**
     * Guarda la selección del usuario (en el orden dado). Quita repetidos conservando la primera aparición
     * y rechaza con ValidationException (campo "shortcuts") si alguna clave no es una pantalla que puede
     * abrir (protege contra claves manipuladas en el navegador) o si quedan más de MAX.
     * Ejemplo: ['kardex', 'users', 'kardex'] se guarda como ['kardex', 'users'].
     *
     * @param  list<string>  $keys
     */
    public static function save(User $user, array $keys): void
    {
        $keys = array_values(array_unique($keys));
        $allowed = array_column(self::available($user), 'key');

        if (array_diff($keys, $allowed) !== []) {
            throw ValidationException::withMessages(['shortcuts' => 'Hay accesos a pantallas que no puedes abrir.']);
        }

        if (count($keys) > self::MAX) {
            throw ValidationException::withMessages(['shortcuts' => 'Elige como máximo '.self::MAX.' accesos directos.']);
        }

        $user->forceFill(['dashboard_shortcuts' => $keys])->save();
    }

    /** Vuelve a la selección predeterminada: guarda null para que selectedKeys() use DEFAULT_KEYS. */
    public static function reset(User $user): void
    {
        $user->forceFill(['dashboard_shortcuts' => null])->save();
    }
}

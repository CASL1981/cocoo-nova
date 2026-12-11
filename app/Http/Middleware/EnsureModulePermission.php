<?php

namespace App\Http\Middleware;

use App\Support\PermissionCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware "module.permission": verifica el permiso de Spatie deducido del NOMBRE de la ruta.
 *
 * Convención: "{slug}.{…}.{accion}". El primer segmento es el slug del módulo y el último se
 * traduce con PermissionCatalog::ROUTE_ACTION_MAP (index/show → read, create/store → create,
 * edit/update → update, destroy → delete, toggle, process, reverse).
 * Ej.: "stock-outs.index" → stock-outs-read; "price-lists.index" → price-lists-read.
 * La URL puede llevar prefijo (pharmacy/stock-outs): solo cuenta el nombre.
 * Es la segunda capa; la Policy (Gate::authorize) se sigue aplicando en cada componente.
 */
class EnsureModulePermission
{
    /**
     * Deja pasar o responde 403.
     *
     * Pasa sin verificar cuando la ruta no tiene nombre, su último segmento no está en
     * ROUTE_ACTION_MAP (ej. "supply-periods.consolidation") o su primer segmento no es un
     * módulo del catálogo. Esas rutas deben protegerse con la Policy del componente.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! $routeName) {
            return $next($request);
        }

        $segments = explode('.', $routeName);
        $module = $segments[0];
        $action = PermissionCatalog::ROUTE_ACTION_MAP[end($segments)] ?? null;

        // Ruta cuyo último segmento no es una acción conocida (ej. 'supply-periods.consolidation')
        // o cuyo módulo no está registrado en el catálogo (ej. 'profile.edit'): no participa de esta
        // convención, se deja pasar.
        if ($action === null || ! array_key_exists($module, PermissionCatalog::MODULES)) {
            return $next($request);
        }

        $permission = PermissionCatalog::permissionName($module, $action);

        abort_unless($request->user()?->can($permission), 403);

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Policies\Concerns\HasStandardModuleAbilities;

/**
 * Autorización de Administrativo → Artículos (línea de permisos supply-articles).
 *
 * Cuando existan las requisiciones y las órdenes de compra, un artículo usado en ellas no se
 * eliminará (solo se inactivará): esa regla se agrega aquí en esa fase.
 */
final class ArticlePolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'supply-articles';
}

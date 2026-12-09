<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\Article;

/**
 * Autorización de Administrativo → Artículos (línea de permisos supply-articles).
 *
 * Habilidades estándar del trait HasStandardModuleAbilities: cada acción exige el permiso de Spatie
 * `supply-articles-{acción}` (read consulta, create crea y duplica, update edita, delete elimina,
 * toggle activa/inactiva, reverse restaura, import importa desde Excel).
 */
final class ArticlePolicy
{
    use HasStandardModuleAbilities {
        delete as private standardDelete;
    }

    protected string $module = 'supply-articles';

    /**
     * Eliminar un artículo: exige `supply-articles-delete` y que no esté en uso (kardex, requisiciones u órdenes de
     * compra; Article::isInUse()). Un artículo en uso solo se inactiva.
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->standardDelete($actor, $model)
            && $model instanceof Article && ! $model->isInUse();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Policies;

use App\Enums\Status;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Autorización del catálogo de agotados (gestionado por Compras).
 *
 * Habilidades estándar sobre la línea de permisos stock-outs (read, create, update, delete, toggle, reverse para
 * restaurar, import), más la regla de un solo agotado activo por código genérico (decisión del 2026-12-09):
 * no se activa ni se restaura uno activo si otro activo ya ocupa su código. No se registra con Gate::policy en
 * PharmacyServiceProvider: Laravel la encuentra por convención de nombres
 * (Modules\Pharmacy\App\Models\StockOut → Modules\Pharmacy\App\Policies\StockOutPolicy).
 */
final class StockOutPolicy
{
    use HasStandardModuleAbilities {
        toggle as private standardToggle;
        restore as private standardRestore;
    }

    protected string $module = 'stock-outs';

    /** Activar/inactivar: inactivar siempre; activar solo si ningún otro agotado activo tiene su código genérico. */
    public function toggle(User $actor, Model $model): bool
    {
        return $this->standardToggle($actor, $model)
            && ! ($model instanceof StockOut && $model->status === Status::Inactive && $model->conflictsWithActive());
    }

    /** Restaurar: un agotado activo no se restaura si otro activo ya ocupa su código genérico. */
    public function restore(User $actor, Model $model): bool
    {
        return $this->standardRestore($actor, $model)
            && ! ($model instanceof StockOut && $model->status === Status::Active && $model->conflictsWithActive());
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\FamilyMember;

/**
 * Grupo familiar de la hoja de vida. Reglas comunes en EmployeeResumeLinePolicy; además, un familiar no se restaura
 * si el empleado ya tiene otro no eliminado con la misma identificación o el mismo nombre (RN-12).
 */
final class FamilyMemberPolicy extends EmployeeResumeLinePolicy
{
    public function restore(User $actor, Model $line): bool
    {
        return parent::restore($actor, $line) && $line instanceof FamilyMember && $line->duplicateField() === null;
    }
}

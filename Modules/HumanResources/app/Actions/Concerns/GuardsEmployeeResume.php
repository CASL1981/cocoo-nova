<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Models\Employee;

/**
 * Reglas comunes de escritura de la hoja de vida: el empleado debe estar activo (RN-04: la de un inactivo solo se
 * consulta) y la línea editada debe ser de ese empleado. Textos vacíos se guardan como null.
 */
trait GuardsEmployeeResume
{
    public const INACTIVE_MESSAGE = 'El empleado no está activo: su hoja de vida solo se puede consultar.';

    /** @throws ValidationException */
    protected function ensureEditable(Employee $employee, ?Model $line): void
    {
        if (! $employee->isActive()) {
            throw ValidationException::withMessages(['employee' => self::INACTIVE_MESSAGE]);
        }

        if ($line !== null && (int) $line->getAttribute('employee_id') !== $employee->id) {
            throw ValidationException::withMessages(['employee' => 'El registro no pertenece a este empleado.']);
        }
    }

    /**
     * Quita los campos sensibles si quien guarda no puede verlos: así no se borran ni se cambian a ciegas.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function withoutSensitive(array $data, array $fields, bool $canViewSensitive): array
    {
        return $canViewSensitive ? $data : array_diff_key($data, array_flip($fields));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function blanksToNull(array $data): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $data);
    }
}

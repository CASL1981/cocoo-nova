<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

/**
 * Evaluaciones de desempeño (pestaña de la hoja de vida) con su propia línea de permisos `employee-evaluations`:
 * read consulta, create agrega, update edita, delete elimina y reverse restaura; todo cambio exige además que el
 * empleado esté activo (reglas comunes en EmployeeResumeLinePolicy).
 */
final class EvaluationPolicy extends EmployeeResumeLinePolicy
{
    protected string $module = 'employee-evaluations';
}

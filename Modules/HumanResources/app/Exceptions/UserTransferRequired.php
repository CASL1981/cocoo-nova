<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * El correo institucional del empleado es el usuario de un empleado retirado: hay que confirmar el traspaso antes de
 * guardar (EmployeeUserAccount::requireConfirmation()). Es una ValidationException para que la importación y cualquier
 * otro llamador sin confirmación lo muestren como un error del campo institutional_email; la pantalla del empleado la
 * atrapa primero y pregunta.
 */
final class UserTransferRequired extends ValidationException {}

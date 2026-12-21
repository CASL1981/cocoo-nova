<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\HumanResources\App\Models\Employee;
use RuntimeException;

/**
 * Punto único para la foto del empleado (2026-12-21). Se guarda en el disco privado `local` (es un dato personal: no
 * tiene URL pública) y se muestra incrustada en el formulario y en la novedad de ingreso (Employee::photoDataUri()).
 * El archivo anterior se borra cuando la foto cambia o se quita.
 */
final class SaveEmployeePhoto
{
    /**
     * @param  ?UploadedFile  $photo  foto nueva; null = conservar la actual (o quitarla si $remove)
     */
    public function execute(Employee $employee, ?UploadedFile $photo, bool $remove = false): void
    {
        if ($photo === null && ! $remove) {
            return;
        }

        $previous = $employee->photo_path;

        $employee->photo_path = $photo !== null
            ? ($photo->store(Employee::PHOTO_DIRECTORY, 'local') ?: throw new RuntimeException('No se pudo guardar la foto del empleado.'))
            : null;
        $employee->save();

        if ($previous !== null && $previous !== $employee->photo_path) {
            Storage::disk('local')->delete($previous);
        }
    }
}

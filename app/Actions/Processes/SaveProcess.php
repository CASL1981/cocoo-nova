<?php

declare(strict_types=1);

namespace App\Actions\Processes;

use App\Models\Process;

/**
 * Crea o actualiza un proceso. Punto único de escritura del catálogo.
 */
final class SaveProcess
{
    /**
     * Crea (sin $process) o actualiza un proceso con datos ya validados (nombre, director, etc.).
     * El director (director_id) es quien aprueba los documentos del proceso.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Process $process = null): Process
    {
        if ($process) {
            $process->update($data);

            return $process;
        }

        return Process::create($data);
    }
}

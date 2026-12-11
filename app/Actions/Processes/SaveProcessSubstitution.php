<?php

declare(strict_types=1);

namespace App\Actions\Processes;

use App\Models\ProcessSubstitution;

/**
 * Crea o actualiza un reemplazo de director. Punto único de escritura: las reglas
 * de vigencia que use la aprobación de requisiciones se apoyan en estos registros.
 */
final class SaveProcessSubstitution
{
    /**
     * Crea (sin $substitution) o actualiza un reemplazo.
     *
     * El reemplazo aprueba en nombre del director entre starts_on y ends_on, según su
     * alcance (scope): "all" = todas las funciones, "requisitions" = solo revisa
     * requisiciones. Sin validaciones propias: llegan ya validadas por el formulario.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?ProcessSubstitution $substitution = null): ProcessSubstitution
    {
        if ($substitution) {
            $substitution->update($data);

            return $substitution;
        }

        return ProcessSubstitution::create($data);
    }
}

<?php

namespace App\Actions\Characteristics;

use App\Models\CharacteristicOption;

/**
 * Punto único de escritura de las opciones de una Característica general.
 *
 * La existencia de la característica padre (no eliminada) la valida el formulario y la Policy
 * (parentIsActive()). Regla propia: una opción no cambia de característica al editarla.
 */
final class SaveCharacteristicOption
{
    /**
     * Crea (sin $option) o actualiza una opción con los datos ya validados.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?CharacteristicOption $option = null): CharacteristicOption
    {
        if ($option !== null) {
            // Una opción existente no se mueve a otra característica (2026-12-10).
            unset($data['characteristic_id']);
        }

        $option ??= new CharacteristicOption;

        $option->fill($data)->save();

        return $option;
    }
}

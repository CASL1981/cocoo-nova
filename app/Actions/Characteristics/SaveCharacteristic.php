<?php

namespace App\Actions\Characteristics;

use App\Models\Characteristic;
use Illuminate\Validation\ValidationException;

/**
 * Punto único de escritura de las Características generales (pantalla de Características).
 *
 * El código de una característica es la llave con la que el resto del sistema busca sus
 * opciones (ej. vat_rates, supply_article_category); por eso se bloquea cuando ya tiene opciones.
 */
final class SaveCharacteristic
{
    /**
     * Crea o actualiza una característica. El código no cambia si ya tiene opciones (isCodeLocked).
     *
     * Rechaza con error de validación en el campo "code" cuando se intenta cambiar el código
     * de una característica bloqueada; el nombre y demás campos sí se pueden corregir.
     *
     * @param  array<string, mixed>  $data  Datos validados por CharacteristicForm.
     * @param  Characteristic|null  $characteristic  null = crear.
     */
    public function execute(array $data, ?Characteristic $characteristic = null): Characteristic
    {
        $characteristic ??= new Characteristic;

        if (isset($data['code']) && $data['code'] !== $characteristic->code && $characteristic->isCodeLocked()) {
            throw ValidationException::withMessages(['code' => 'El código no se puede cambiar: la característica ya tiene opciones en uso.']);
        }

        $characteristic->fill($data)->save();

        return $characteristic;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\EconomicActivities;

use App\Models\EconomicActivity;
use Illuminate\Validation\ValidationException;

/**
 * Punto único de escritura de actividades económicas CIIU (pantalla e importación).
 *
 * Regla: una actividad en uso por algún FO-300-01 no cambia su código (los formatos guardados y sus
 * PDF quedarían con otro CIIU); su descripción y su estado sí se pueden corregir.
 */
final class SaveEconomicActivity
{
    public const CODE_LOCKED_MESSAGE = 'No se puede cambiar el código: la actividad ya está en uso en proveedores.';

    /**
     * Crea o actualiza una actividad CIIU.
     *
     * El código se compara como texto ("0111" ≠ "111"): si cambia y la actividad está en uso
     * (economic_activity_id o employer_economic_activity_id de algún FO-300-01), se rechaza
     * con CODE_LOCKED_MESSAGE en el campo "code". Una actividad nueva nunca está bloqueada.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?EconomicActivity $activity = null): EconomicActivity
    {
        $activity ??= new EconomicActivity;

        if ($activity->exists && array_key_exists('code', $data) && (string) $data['code'] !== $activity->code && $activity->isInUse()) {
            throw ValidationException::withMessages(['code' => self::CODE_LOCKED_MESSAGE]);
        }

        $activity->fill($data)->save();

        return $activity;
    }
}

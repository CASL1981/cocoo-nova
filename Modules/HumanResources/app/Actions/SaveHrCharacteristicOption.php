<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Crea o actualiza una opción de Talento Humano.
 *
 * Proceso y jefe inmediato solo aplican a Cargos (en otras características se guardan vacíos).
 * El jefe inmediato es otro cargo de la misma característica y no puede ser el propio cargo
 * ni uno de sus subordinados.
 *
 * El proceso del cargo es el proceso de sus empleados y de sus usuarios (2026-12-16): si cambia, se sincronizan los
 * usuarios de esos empleados y syncedUsers() dice cuántos cambiaron, para avisarlo en pantalla.
 */
final class SaveHrCharacteristicOption
{
    private int $syncedUsers = 0;

    public function __construct(private readonly SyncEmployeeUser $sync = new SyncEmployeeUser) {}

    /** Usuarios del sistema actualizados por el último guardado (cambio de proceso del cargo). */
    public function syncedUsers(): int
    {
        return $this->syncedUsers;
    }

    /** @param array<string, mixed> $data */
    public function execute(array $data, ?HrCharacteristicOption $option = null): HrCharacteristicOption
    {
        $option ??= new HrCharacteristicOption;
        $characteristicId = (int) ($data['hr_characteristic_id'] ?? $option->hr_characteristic_id);
        $characteristic = HrCharacteristic::withTrashed()->findOrFail($characteristicId);

        if (! $characteristic->isPositions()) {
            $data['process_id'] = null;
            $data['parent_id'] = null;
            $data['functions'] = null;
        }

        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId !== null) {
            $parentValid = HrCharacteristicOption::query()
                ->whereKey($parentId)->where('hr_characteristic_id', $characteristicId)->exists();

            if (! $parentValid || $option->wouldCreateCycle($parentId)) {
                throw ValidationException::withMessages(['parent_id' => 'El jefe inmediato debe ser otro cargo y no puede ser uno de sus subordinados.']);
            }
        }

        $option->fill($data);
        $processChanged = $option->exists && $option->isDirty('process_id');
        $option->save();

        $this->syncedUsers = $processChanged ? $this->sync->forPosition($option->id) : 0;

        return $option;
    }
}

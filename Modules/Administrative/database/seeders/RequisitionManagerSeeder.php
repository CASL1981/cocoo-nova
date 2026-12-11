<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Cargos que gestionan las requisiciones (reciben los avisos de Administrativa), definidos por el usuario el
 * 2026-11-19. Requiere los cargos de PositionSeeder. Solo llena el parámetro si está vacío: no pisa lo que se
 * haya cambiado en Períodos → Parámetros del proceso.
 *
 * Con el parámetro vacío, los avisos de Administrativa llegan a todos los que tienen supply-periods-process
 * (RequisitionReviewRules::managers()); con cargos, solo a quienes además tienen uno de esos cargos.
 */
final class RequisitionManagerSeeder extends Seeder
{
    /** Nombres exactos de los cargos de PositionSeeder::POSITIONS que gestionan las requisiciones. */
    public const POSITIONS = ['Director Administrativo', 'Auxiliar Administrativo', 'Secretaria'];

    /**
     * Guarda en AdministrativeSettings::manager_positions los ids de esos cargos (opciones no eliminadas de la
     * característica de Talento Humano "positions"). Un nombre que no exista simplemente no se incluye; si no
     * existe ninguno se guarda [] y la próxima ejecución lo vuelve a intentar.
     */
    public function run(AdministrativeSettings $settings): void
    {
        if ($settings->managerPositionIds() !== []) {
            return;
        }

        $settings->manager_positions = array_values(HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->whereIn('name', self::POSITIONS)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $settings->save();
    }
}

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
 */
final class RequisitionManagerSeeder extends Seeder
{
    public const POSITIONS = ['Director Administrativo', 'Auxiliar Administrativo', 'Secretaria'];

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

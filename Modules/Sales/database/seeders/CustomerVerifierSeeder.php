<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Seeders;

use App\Settings\CompanySettings;
use Illuminate\Database\Seeder;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Cargos que verifican el formato de clientes (Datos de la empresa), decididos por el usuario el 2026-12-21:
 * Auxiliar de Compras y Coordinador de Compras. Requiere los cargos de PositionSeeder. Solo llena la lista si está
 * vacía: no pisa lo que se haya cambiado en pantalla.
 */
final class CustomerVerifierSeeder extends Seeder
{
    /** Nombres exactos de los cargos de Talento Humano; uno que no exista se ignora. */
    public const VERIFIERS = ['Auxiliar de Compras', 'Coordinador de Compras'];

    public function run(CompanySettings $settings): void
    {
        if ($settings->customerVerifierPositions() !== []) {
            return;
        }

        $settings->customer_verifier_positions = array_values(HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->whereIn('name', self::VERIFIERS)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $settings->save();
    }
}

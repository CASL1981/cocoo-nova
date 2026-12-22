<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProviderScope;
use App\Settings\CompanySettings;
use Illuminate\Database\Seeder;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Cargos que verifican proveedores (Datos de la empresa), definidos por el usuario el 2026-11-06.
 * Requiere los cargos de PositionSeeder. Solo llena un tipo sin cargos configurados: no pisa lo
 * que se haya cambiado en pantalla.
 */
final class ProviderVerifierSeeder extends Seeder
{
    /**
     * Alcance del proveedor (valor de ProviderScope) => nombres exactos de los cargos de Talento Humano
     * que, además del permiso `process`, pueden verificar el FO-300-01 de ese alcance.
     * Un nombre que no exista como cargo se ignora en silencio.
     */
    public const VERIFIERS = [
        'administrative' => ['Auxiliar Administrativo', 'Analista de Contratación', 'Director Administrativo', 'Secretaria'],
        'commercial' => ['Coordinador de Compras', 'Director Comercial y de Mercadeo', 'Auxiliar de Compras', 'Asistente Comercial'],
    ];

    /**
     * Guarda en CompanySettings::provider_verifier_positions los ids de cargo por alcance.
     * Ejemplo: si "administrative" ya tiene cargos elegidos en pantalla, se conserva tal cual y solo
     * se llena "commercial" si está vacío. Vacío en la configuración = sin restricción por cargo.
     */
    public function run(CompanySettings $settings): void
    {
        // Mapa nombre del cargo => id, solo opciones de la característica de Cargos.
        $positions = HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->pluck('id', 'name');

        $configured = $settings->provider_verifier_positions;

        foreach (self::VERIFIERS as $scope => $names) {
            if ($settings->verifierPositions(ProviderScope::from($scope)) === []) {
                $configured[$scope] = array_values($positions->only($names)->map(fn ($id) => (int) $id)->all());
            }
        }

        $settings->provider_verifier_positions = $configured;
        $settings->save();
    }
}

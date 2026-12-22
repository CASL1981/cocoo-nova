<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Seeders;

use App\Settings\CompanySettings;
use Illuminate\Database\Seeder;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Cargos iniciales de los vendedores de clientes (Datos de la empresa → Revisión del formato de clientes): solo los
 * usuarios con estos cargos se eligen como vendedor de un cliente. Corre después de PositionSeeder y antes de
 * CustomerSeeder (que asocia el vendedor del archivo con estos usuarios). Solo llena la lista vacía: no pisa lo que se
 * haya cambiado en pantalla.
 */
final class CustomerSellerSeeder extends Seeder
{
    /** Nombres exactos de los cargos de Talento Humano; uno que no exista se ignora. */
    public const SELLERS = ['Representante de Ventas', 'Auxiliar de Ventas'];

    public function run(CompanySettings $settings): void
    {
        if ($settings->customerSellerPositions() !== []) {
            return;
        }

        $settings->customer_seller_positions = array_values(HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->whereIn('name', self::SELLERS)
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $settings->save();
    }
}

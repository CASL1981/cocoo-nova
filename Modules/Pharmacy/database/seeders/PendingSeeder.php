<?php

namespace Modules\Pharmacy\Database\Seeders;

use App\Models\CharacteristicOption;
use App\Models\User;
use Database\Seeders\CharacteristicOptionSeeder;
use Database\Seeders\ServicePointSeeder;
use Illuminate\Database\Seeder;
use Modules\Pharmacy\App\Models\Pending;

/**
 * Pendientes de prueba para desarrollo.
 *
 * Usa solo las sedes reales de ServicePointSeeder, los usuarios existentes y las
 * opciones activas de las características, para que los registros sembrados
 * pasen la validación del formulario al editarlos.
 *
 * Solo para desarrollo: lo llama PharmacyDatabaseSeeder, que DatabaseSeeder no invoca (se corre a mano con
 * db:seed --class). No es idempotente: cada ejecución agrega 30 pendientes más, sin ítems.
 */
class PendingSeeder extends Seeder
{
    /**
     * Crea 30 pendientes Activos con la factory: destino entre las sedes sembradas, solicitante entre los usuarios
     * existentes (recycle evita que la factory cree sedes y usuarios nuevos) y categoría, EPS, modalidad de
     * contratación y forma de facturación tomadas al azar de las opciones activas de sus características
     * (se guarda el texto, no la opción). Falla si alguna de esas características no tiene opciones activas.
     */
    public function run(): void
    {
        // Ambos seeders son idempotentes: garantizan sedes y opciones aunque se ejecute solo este seeder.
        $this->call([ServicePointSeeder::class, CharacteristicOptionSeeder::class]);

        $options = fn (string $code) => CharacteristicOption::forCharacteristicCode($code)->values();

        $categories = $options(Pending::CATEGORY_CHARACTERISTIC_CODE);
        $eps = $options(Pending::EPS_CHARACTERISTIC_CODE);
        $modalities = $options(Pending::CONTRACTING_MODALITY_CHARACTERISTIC_CODE);
        $invoicingMethods = $options(Pending::INVOICING_METHOD_CHARACTERISTIC_CODE);

        Pending::factory()
            ->count(30)
            ->recycle(ServicePointSeeder::seeded())
            ->recycle(User::all())
            ->state(fn () => [
                'category' => $categories->random(),
                'eps' => $eps->random(),
                'contracting_modality' => $modalities->random(),
                'invoicing_method' => $invoicingMethods->random(),
            ])
            ->create();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Seeders;

use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Modules\Administrative\App\Actions\ImportRequisitionHistory;

/**
 * Historial de consumo del sistema anterior (paso 11, 2026-11-24): hoja admin_requisition_history de
 * database/DB.xlsx, resultado de doc/consulta-historial-requisiciones.sql (últimos 3 períodos: JUL–AGO, SEP–OCT y
 * NOV–DIC 2026). Crea requisiciones iniciales Cerradas con ImportRequisitionHistory. Idempotente: se puede volver a
 * correr (`php artisan db:seed --class="Modules\Administrative\Database\Seeders\RequisitionHistorySeeder"`) después de
 * crear un usuario que faltaba, y solo agrega lo que no se había cargado.
 */
final class RequisitionHistorySeeder extends Seeder
{
    public const SHEET = 'admin_requisition_history';

    public function run(ImportRequisitionHistory $import): void
    {
        $result = $import->execute(DatabaseWorkbook::rows(self::SHEET));

        $this->command->info("Historial de requisiciones: {$result['created']} cargada(s), {$result['existing']} ya estaban.");

        foreach ($result['warnings'] as $warning) {
            $this->command->warn($warning);
        }
    }
}

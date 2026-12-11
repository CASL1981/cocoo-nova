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
 *
 * Columnas de la hoja (las que lee ImportRequisitionHistory): legacy_order_id, requested_at, requester_email,
 * period_starts_on (Y-m-d), article_legacy_id, article_name, quantity, category, approver_email, approved_on,
 * received_on, received_by, legacy_status, rating y observations. El empleado se busca por correo, el período por
 * starts_on y el artículo por legacy_ids; lo que no casa no detiene la carga: se informa como aviso por consola.
 * Corre después de AdministrativeArticleSeeder y PeriodSeeder, y antes de RequisitionDemoSeeder.
 */
final class RequisitionHistorySeeder extends Seeder
{
    /** Nombre de la hoja de DB.xlsx (máximo 31 caracteres por límite de Excel). */
    public const SHEET = 'admin_requisition_history';

    /** Delega toda la carga en ImportRequisitionHistory (una transacción) e imprime el resumen y los avisos. */
    public function run(ImportRequisitionHistory $import): void
    {
        $result = $import->execute(DatabaseWorkbook::rows(self::SHEET));

        $this->command->info("Historial de requisiciones: {$result['created']} cargada(s), {$result['existing']} ya estaban.");

        foreach ($result['warnings'] as $warning) {
            $this->command->warn($warning);
        }
    }
}

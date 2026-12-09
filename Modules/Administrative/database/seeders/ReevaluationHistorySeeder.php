<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\ProviderScope;
use App\Models\ProviderLinkage;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Actions\ReevaluationWorkflow;
use Modules\Administrative\App\Models\Reevaluation;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Reevaluaciones ya hechas en Excel (decisión del 2026-12-04: la de OASIS 2026) desde la hoja "admin_reevaluations" de
 * database/DB.xlsx: provider_nit, evaluated_on, supply_description, scales (escala de cada criterio activo, en su orden,
 * separadas por coma), conditions y observations. Se crean con ReevaluationWorkflow (el proveedor debe ser elegible:
 * administrativo activo con criterio de impacto Alto) y quedan Finalizadas. Corre después de ReevaluationCriterionSeeder
 * y de ProviderSeeder; idempotente por proveedor y año. Lo que no casa se informa y se omite.
 */
class ReevaluationHistorySeeder extends Seeder
{
    public const SHEET = 'admin_reevaluations';

    public function run(ReevaluationWorkflow $workflow): void
    {
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            $line = self::SHEET.', fila '.($index + 2);
            $date = is_numeric($row['evaluated_on'] ?? null)
                ? ExcelDate::excelToDateTimeObject((float) $row['evaluated_on'])->format('Y-m-d')
                : (string) $row['evaluated_on'];
            $linkage = ProviderLinkage::query()->where('scope', ProviderScope::Administrative)
                ->whereHas('provider', fn ($query) => $query->where('identification', trim((string) $row['provider_nit'])))->first();

            if ($linkage === null) {
                $this->command->warn("{$line}: no hay proveedor administrativo con NIT {$row['provider_nit']}; se omite.");

                continue;
            }

            if (Reevaluation::query()->where('provider_linkage_id', $linkage->id)->where('year', (int) substr($date, 0, 4))->exists()) {
                continue;
            }

            try {
                DB::transaction(function () use ($workflow, $linkage, $date, $row): void {
                    $reevaluation = $workflow->create($linkage, $date);
                    $scales = array_map('intval', array_map('trim', explode(',', (string) $row['scales'])));

                    foreach ($reevaluation->items()->get()->values() as $position => $item) {
                        $workflow->score($reevaluation, $item->id, $scales[$position] ?? null);
                    }

                    $workflow->updateHeader($reevaluation, [
                        'evaluated_on' => $date,
                        'supply_description' => filled($row['supply_description'] ?? null) ? trim((string) $row['supply_description']) : $reevaluation->supply_description,
                        'conditions' => filled($row['conditions'] ?? null) ? trim((string) $row['conditions']) : null,
                        'observations' => filled($row['observations'] ?? null) ? trim((string) $row['observations']) : null,
                    ]);
                    $workflow->finalize($reevaluation, null);
                });
                $created++;
            } catch (ValidationException $e) {
                $this->command->warn("{$line}: ".collect($e->errors())->flatten()->first());
            }
        }

        $this->command->info("Reevaluaciones cargadas desde DB.xlsx: {$created}.");
    }
}

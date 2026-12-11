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
use RuntimeException;

/**
 * Reevaluaciones ya hechas en Excel (decisión del 2026-12-04: la de OASIS 2026) desde la hoja "admin_reevaluations" de
 * database/DB.xlsx: provider_nit, evaluated_on, supply_description, scales (escala de cada criterio activo, en su orden,
 * separadas por coma), conditions y observations. Se crean con ReevaluationWorkflow (el proveedor debe ser elegible:
 * administrativo activo con criterio de impacto Alto) y quedan Finalizadas. Corre después de ReevaluationCriterionSeeder
 * y de ProviderSeeder; idempotente por proveedor y año. Lo que no casa se informa y se omite.
 */
class ReevaluationHistorySeeder extends Seeder
{
    /** Nombre de la hoja de DB.xlsx. */
    public const SHEET = 'admin_reevaluations';

    /**
     * Por cada fila: busca la vinculación administrativa del NIT, omite si ya hay reevaluación de ese año y, en una
     * transacción, crea el Borrador, califica cada criterio, completa el encabezado y la finaliza (sin actor: null).
     *
     * scales "5,4,5,1" se asigna en el orden de los ítems copiados (sort_order y luego id): la primera escala al
     * primer criterio, etc. Si faltan escalas, el ítem queda sin calificar y finalize() lo rechaza. La calificación
     * la calcula el flujo: Σ(escala × peso) / Σ(peso × escala máxima) × 100 (ej. pesos 50/50, escalas 5 y 4 de
     * máximo 5 → (250 + 200) / 500 × 100 = 90, Aprobado).
     *
     * Solo los errores de validación del flujo (ValidationException: proveedor no elegible, fecha futura, pesos que
     * no suman 100, escala fuera de rango…) se informan y se omite la fila con todo revertido; cualquier otra
     * excepción detiene la carga.
     */
    public function run(ReevaluationWorkflow $workflow): void
    {
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            $line = self::SHEET.', fila '.$index;
            // Serie de Excel, AAAA-MM-DD o DD/MM/AAAA → Y-m-d (DatabaseWorkbook::date); vacía o no válida se informa
            // y la fila se omite (2026-12-10: antes un "05/01/2026" se leía como mes/día).
            try {
                $date = DatabaseWorkbook::date($row['evaluated_on'] ?? null) ?? throw new RuntimeException('sin fecha de evaluación.');
            } catch (RuntimeException $e) {
                $this->command->warn("{$line}: {$e->getMessage()} Se omite.");

                continue;
            }
            $linkage = ProviderLinkage::query()->where('scope', ProviderScope::Administrative)
                ->whereHas('provider', fn ($query) => $query->where('identification', trim((string) $row['provider_nit'])))->first();

            if ($linkage === null) {
                $this->command->warn("{$line}: no hay proveedor administrativo con NIT {$row['provider_nit']}; se omite.");

                continue;
            }

            // Una reevaluación por proveedor y año: si ya existe (cargada antes o hecha en la pantalla) no se toca.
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
                        // Vacío conserva la que propuso el flujo al crear el Borrador (la descripción del criterio FO-400-37).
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

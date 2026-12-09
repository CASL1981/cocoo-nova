<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\Status;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Modules\Administrative\App\Actions\SaveReevaluationCriterion;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Criterios de reevaluación (FO-400-38 v4, hoja "2026" del archivo de OASIS) desde la hoja
 * "admin_reevaluation_criteria" de database/DB.xlsx: sort_order, name, description, weight, low_label, low_value,
 * mid_label, mid_value, high_label, high_value y status. Idempotente: un criterio que ya existe por nombre no se toca.
 */
class ReevaluationCriterionSeeder extends Seeder
{
    public const SHEET = 'admin_reevaluation_criteria';

    public function run(SaveReevaluationCriterion $save): void
    {
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $row) {
            $name = trim((string) $row['name']);

            if (ReevaluationCriterion::withTrashed()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                continue;
            }

            $save->execute([
                'sort_order' => (int) $row['sort_order'],
                'name' => $name,
                'description' => filled($row['description'] ?? null) ? trim((string) $row['description']) : null,
                'weight' => (int) $row['weight'],
                'low_label' => trim((string) $row['low_label']),
                'low_value' => (int) $row['low_value'],
                'mid_label' => trim((string) $row['mid_label']),
                'mid_value' => (int) $row['mid_value'],
                'high_label' => trim((string) $row['high_label']),
                'high_value' => (int) $row['high_value'],
                'status' => mb_strtolower((string) ($row['status'] ?? '')) === 'inactivo' ? Status::Inactive : Status::Active,
            ]);
            $created++;
        }

        $this->command->info("{$created} criterios de reevaluación cargados (los activos suman ".ReevaluationCriterion::activeWeight().').');
    }
}

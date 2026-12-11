<?php

namespace Modules\Administrative\Database\Seeders;

use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Modules\Administrative\App\Imports\EvaluationCriterionImporter;
use Modules\Administrative\App\Models\EvaluationCriterion;
use RuntimeException;

/**
 * Criterios de evaluación de proveedores (FO-400-37 v4, hoja "2026" de doc/evalución proveedores) desde la hoja
 * "admin_evaluation_criteria" de database/DB.xlsx, con la redacción depurada (decisión del 2026-12-04).
 *
 * Columnas (las de EvaluationCriterionImporter): supply_type (Bien/Servicio), description, impact (Alto/Medio/Bajo),
 * follow_up (opción de provider_follow_up_method) y status. Corre antes de ProviderSeeder (la hoja providers puede
 * traer el criterio de cada proveedor administrativo). Idempotente: un criterio que ya existe por descripción no se toca.
 */
class EvaluationCriterionSeeder extends Seeder
{
    /** Nombre de la hoja de DB.xlsx. */
    public const SHEET = 'admin_evaluation_criteria';

    /**
     * Carga cada fila con las mismas reglas que la importación de la pantalla: prepare() convierte las etiquetas
     * (ej. "Alto" → valor del enum ProviderImpact), rules() valida y save() escribe con SaveEvaluationCriterion.
     * La descripción se compara sin mayúsculas e incluye eliminados (misma regla de unicidad del modelo).
     * Una fila inválida detiene la carga con RuntimeException indicando la fila de Excel; las filas anteriores
     * ya quedaron guardadas (no hay transacción global).
     */
    public function run(): void
    {
        $importer = new EvaluationCriterionImporter;
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            // Solo las columnas que conoce el importador: cualquier columna extra de la hoja se ignora.
            $row = $importer->prepare(array_intersect_key($row, $importer->columns()));
            $description = trim((string) ($row['description'] ?? ''));

            if (EvaluationCriterion::withTrashed()->whereRaw('LOWER(description) = ?', [mb_strtolower($description)])->exists()) {
                continue;
            }

            $validator = Validator::make($row, $importer->rules());

            if ($validator->fails()) {
                throw new RuntimeException(self::SHEET.', fila '.$index.': '.$validator->errors()->first());
            }

            // null = registro nuevo (el importador recibe el existente cuando actualiza).
            $importer->save($validator->validated(), null);
            $created++;
        }

        $this->command->info("{$created} criterios de evaluación cargados.");
    }
}

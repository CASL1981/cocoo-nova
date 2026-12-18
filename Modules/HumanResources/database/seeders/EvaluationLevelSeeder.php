<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Niveles iniciales de evaluación (decisión D2 del 2026-12-15): menor que 3.00 Crítica, 3.00 a 4.00 Aceptable y
 * mayor que 4.00 Satisfactorio. Solo se crean si la tabla está vacía (incluidos eliminados): no pisa lo configurado.
 */
final class EvaluationLevelSeeder extends Seeder
{
    /** Nombre => [mínimo, máximo, color]. */
    public const LEVELS = [
        'Crítica' => ['1.00', '2.99', EvaluationLevelColor::Danger],
        'Aceptable' => ['3.00', '4.00', EvaluationLevelColor::Warning],
        'Satisfactorio' => ['4.01', '5.00', EvaluationLevelColor::Success],
    ];

    public function run(): void
    {
        if (EvaluationLevel::withTrashed()->exists()) {
            return;
        }

        foreach (self::LEVELS as $name => [$min, $max, $color]) {
            EvaluationLevel::query()->create(['name' => $name, 'min_result' => $min, 'max_result' => $max, 'color' => $color, 'status' => 'active']);
        }
    }
}

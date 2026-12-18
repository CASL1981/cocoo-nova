<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use App\Enums\Status;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Punto único de escritura de los niveles de evaluación: rango dentro de 1.00–5.00 con mínimo ≤ máximo, nombre único
 * entre los no eliminados (sin distinguir mayúsculas) y, si el nivel queda activo, sin cruce con otro nivel activo.
 * Cambiar un nivel no altera las evaluaciones ya registradas (guardan su propia interpretación).
 */
final class SaveEvaluationLevel
{
    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?EvaluationLevel $level = null): EvaluationLevel
    {
        $level ??= new EvaluationLevel(['status' => Status::Active]);
        $level->fill([...$data, 'name' => trim((string) ($data['name'] ?? ''))]);

        $min = EvaluationLevel::cents($level->min_result);
        $max = EvaluationLevel::cents($level->max_result);

        if ($min < EvaluationLevel::MIN_CENTS || $max > EvaluationLevel::MAX_CENTS) {
            throw ValidationException::withMessages(['min_result' => 'El rango debe estar entre 1.00 y 5.00.']);
        }

        if ($max < $min) {
            throw ValidationException::withMessages(['max_result' => 'El máximo no puede ser menor que el mínimo.']);
        }

        $duplicate = EvaluationLevel::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($level->name)])
            ->when($level->exists, fn ($query) => $query->whereKeyNot($level->id))->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'Ya existe un nivel con ese nombre.']);
        }

        $other = $level->status === Status::Active ? $level->overlappingLevel() : null;

        if ($other !== null) {
            throw ValidationException::withMessages(['min_result' => "El rango se cruza con el nivel {$other->name} ({$other->rangeLabel()})."]);
        }

        $level->save();

        return $level;
    }
}

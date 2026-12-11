<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;

/**
 * Fábrica de requisiciones de suministros (tabla `administrative_requisitions`), sin líneas.
 *
 * @extends Factory<Requisition>
 */
final class RequisitionFactory extends Factory
{
    protected $model = Requisition::class;

    /**
     * Estado por defecto: requisición Ordinaria de Papelería en Borrador, de un usuario nuevo en un
     * período nuevo. Sin snapshot de proceso/sede ni proceso revisor (se fijan al enviar en la app).
     * Ojo: cada requisición crea su propio Period y `starts_on` es único; para varias requisiciones
     * crear el período una vez y pasarlo en `period_id`.
     * El usuario nace con `can_request_supplies` = false: las pruebas del empleado deben activarlo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Reutiliza el período del mes actual si ya existe (starts_on es único: dos períodos nuevos del mismo
            // mes chocaban, 2026-12-10); si no hay, crea uno con PeriodFactory.
            'period_id' => fn () => Period::query()->whereDate('starts_on', now()->startOfMonth()->toDateString())->value('id') ?? Period::factory(),
            'user_id' => User::factory(),
            'category' => 'Papelería',
            'type' => 'ordinary',
            'status' => 'draft',
        ];
    }
}

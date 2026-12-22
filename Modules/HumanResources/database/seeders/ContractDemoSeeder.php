<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Seeders;

use App\Enums\Status;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Contratos de ejemplo (2026-12-21), solo fuera de producción: uno de cada plantilla para revisar los PDF contra los
 * contratos reales. Condiciones ficticias. El empleado es el primer activo sin contrato que tenga el cargo indicado
 * (los empleados salen de DB.xlsx); no se escriben identificaciones porque el repositorio es público (2026-12-22).
 * Pasan por ContractWorkflow (mismas reglas que la pantalla) y se omiten si no hay un empleado con ese cargo.
 */
final class ContractDemoSeeder extends Seeder
{
    /** @var list<array<string, int|string|null>> */
    private const CONTRACTS = [
        [
            'contract_type' => 'indefinite',
            'hiring_date' => '2007-06-27',
            'end_date' => null,
            'probation_days' => 60,
            'position_name' => 'Coordinador Contable',
            'service_point_code' => '1',
            'work_municipality_code' => '23001',
            'salary' => 5900000,
            'work_schedule' => 'Lunes a viernes',
            'job' => null,
            'functions' => null,
        ],
        [
            'contract_type' => 'work_labor',
            'hiring_date' => '2025-11-16',
            'end_date' => null,
            'probation_days' => 30,
            'position_name' => 'Auxiliar Contable',
            'service_point_code' => '1',
            'work_municipality_code' => '23001',
            'salary' => 1900000,
            'work_schedule' => 'Lunes a viernes',
            'job' => 'DESARROLLAR LAS FUNCIONES AUXILIAR CONTABLE',
            'functions' => null,
        ],
        [
            'contract_type' => 'fixed_term',
            'hiring_date' => '2026-03-08',
            'end_date' => '2027-01-31',
            'probation_days' => 60,
            'position_name' => 'Tesorero',
            'service_point_code' => '1',
            'work_municipality_code' => '23001',
            'salary' => 2534000,
            'work_schedule' => 'Lunes a viernes',
            'job' => null,
            'functions' => '1. Registrar los ingresos y egresos diarios. 2. Elaborar las conciliaciones bancarias. 3. Programar los pagos a proveedores. 4. Custodiar los títulos valores. 5. Las demás que le asigne su jefe inmediato.',
        ],
    ];

    public function run(ContractWorkflow $workflow): void
    {
        if (app()->isProduction()) {
            return;
        }

        foreach (self::CONTRACTS as $row) {
            $positionId = $this->positionId((string) $row['position_name']);
            $employee = $positionId === null ? null : Employee::query()
                ->where('position_id', $positionId)
                ->where('status', Status::Active)
                ->whereDoesntHave('contracts')
                ->orderBy('id')
                ->first();

            if ($employee === null) {
                $this->command->warn("Contrato de ejemplo omitido: no hay un empleado activo sin contrato con el cargo {$row['position_name']}.");

                continue;
            }

            $data = [
                'employee_id' => $employee->id,
                'contract_type' => $row['contract_type'],
                'hiring_date' => $row['hiring_date'],
                'end_date' => $row['end_date'],
                'probation_days' => $row['probation_days'],
                'position_id' => $positionId,
                'service_point_id' => ServicePoint::query()->where('code', $row['service_point_code'])->value('id'),
                'work_municipality_id' => GeographicLocation::query()->where('code', $row['work_municipality_code'])->value('id'),
                'salary' => $row['salary'],
                'work_schedule' => $row['work_schedule'],
                'job' => $row['job'],
                'functions' => $row['functions'],
            ];

            // DatabaseSeeder corre sin eventos de modelo (WithoutModelEvents): se restauran solo aquí para que el modelo
            // asigne el uuid (RN-07) y los userstamps, como al registrarlo en la pantalla.
            $dispatcher = Model::getEventDispatcher();
            Model::setEventDispatcher(app(Dispatcher::class));

            try {
                // El contrato queda creado por el primer usuario (administrador), como si lo registrara en la pantalla.
                Auth::onceUsingId((int) User::query()->orderBy('id')->value('id'));
                $workflow->save($data);
            } catch (ValidationException $e) {
                $this->command->warn("Contrato de ejemplo {$row['position_name']} omitido: ".collect($e->errors())->flatten()->first());
            } finally {
                $dispatcher === null ? Model::unsetEventDispatcher() : Model::setEventDispatcher($dispatcher);
            }
        }
    }

    /** Id del cargo por su nombre (Talento Humano → Cargos). */
    private function positionId(string $name): ?int
    {
        $id = HrCharacteristicOption::query()->where('name', $name)
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}

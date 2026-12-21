<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Seeders;

use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Contratos de ejemplo (2026-12-21), solo fuera de producción: uno de cada plantilla para revisar los PDF contra los
 * contratos reales. Condiciones ficticias; el empleado se busca por identificación (su nombre sale de DB.xlsx). Pasan
 * por ContractWorkflow (mismas reglas que la pantalla) y se omiten si el empleado no existe o ya tiene contrato.
 */
final class ContractDemoSeeder extends Seeder
{
    /** @var list<array<string, int|string|null>> */
    private const CONTRACTS = [
        [
            'identification' => '70000001',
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
            'identification' => '1000000002',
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
            'identification' => '50000003',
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
            'functions' => '1. Realizar seguimiento a pendientes de farmacia y clientes diariamente. 2. Generar ordenes de compras y enviar por
correo electrónico. 3. Realizar Seguimiento de órdenes de compra (llamar al proveedor, escribir al proveedor mediante
e-mail, WhatsApp u otro medio de comunicación necesario hasta conseguir respuesta sobre el trámite de despacho,
pendientes, productos agotados, cartas de agotados y/o desabastecimiento y demás novedades referentes a los
productos solicitados en la orden de compra). 4. Diligenciar el archivo de seguimiento de órdenes de compra,
actualizar constantemente la información en lo referente a estado de los productos solicitados en las órdenes de
COOPERATIVA DE EMPRESAS SOCIALES DEL ESTADO DE CÓRDOBA –
COODESCOR–
CONTRATO INDIVIDUAL DE TRABAJO A TÉRMINO FIJO INFERIOR A UN AÑO
Página 2 de 6
compra. 5. Realizar ajustes a órdenes de compra. 6. Realizar nota de proveedor. 7. Crear Ítem. 8. Revisión de facturas
versus órdenes de compra. 9. Enviar comunicado a los proveedores por defectos administrativos. 10. Reportar a
ventas clientes y ventas farmacias el estado de los pendientes. 11. Gestionar consecución de cartas de agotado para
elaboración de circulares de desabastecimiento. 12. Gestionar reporte de desabastecimiento para enviar al Ministerio
de Salud y Alianzcoop. 13. Realizar actualización de datos de los proveedores. 14. Realizar reevaluación de
proveedores. 15. Realizar Proceso de acuse ante la Dian de facturas electrónicas. 16. Realizar asignación de precio
manual. 17. Realizar reporte de Novedades de precio en contrato. 18. Participar en la elaboración de presupuesto de
compra anual',
        ],
    ];

    public function run(ContractWorkflow $workflow): void
    {
        if (app()->isProduction()) {
            return;
        }

        foreach (self::CONTRACTS as $row) {
            $employee = Employee::query()->where('identification', $row['identification'])->first();

            if ($employee === null || Contract::query()->where('employee_id', $employee->id)->exists()) {
                $this->command?->warn("Contrato de ejemplo omitido: empleado {$row['identification']} inexistente o con contrato.");

                continue;
            }

            $data = [
                'employee_id' => $employee->id,
                'contract_type' => $row['contract_type'],
                'hiring_date' => $row['hiring_date'],
                'end_date' => $row['end_date'],
                'probation_days' => $row['probation_days'],
                'position_id' => $this->positionId((string) $row['position_name']) ?? $employee->position_id,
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
                $this->command?->warn("Contrato de ejemplo {$row['identification']} omitido: ".collect($e->errors())->flatten()->first());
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

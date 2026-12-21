<?php

use App\Support\Indicators\HumanResourcesIndicators;
use App\Support\Indicators\IndicatorPeriod;
use Livewire\Livewire;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;

beforeEach(function (): void {
    $this->travelTo('2026-06-15');
});

it('abre los indicadores con lectura de empleados, contratos o evaluaciones y muestra solo los bloques permitidos', function (): void {
    $this->actingAs(userWith())->get(route('indicators.human-resources'))->assertForbidden();

    $this->actingAs(userWith('employees-read'))->get(route('indicators.human-resources'))
        ->assertOk()->assertSee('Composición de la planta')->assertDontSee('Contratos y seguridad social')->assertDontSee('Evaluaciones de desempeño');

    $this->actingAs(userWith('employee-contracts-read'))->get(route('indicators.human-resources'))
        ->assertOk()->assertSee('Contratos y seguridad social')->assertSee('Rotación')->assertDontSee('Composición de la planta');

    $this->actingAs(userWith('employee-evaluations-read'))->get(route('indicators.human-resources'))
        ->assertOk()->assertSee('Evaluaciones de desempeño')->assertDontSee('Planta y rotación');

    Livewire::actingAs(actingAsAdmin())->test('pages::indicators.human-resources')->set('month', 6)->set('year', 2026)->assertOk();
});

it('calcula ingresos, retiros y rotación del período y los contratos por vencer', function (): void {
    $period = new IndicatorPeriod(2026, 6);

    Contract::factory()->count(3)->create(['hiring_date' => '2025-01-10']);
    Contract::factory()->create(['hiring_date' => '2026-06-02']);
    Contract::factory()->terminated()->create(['hiring_date' => '2024-03-01', 'retired_on' => '2026-06-10', 'retirement_reason' => 'Renuncia voluntaria']);
    Contract::factory()->terminated()->create(['hiring_date' => '2024-03-01', 'retired_on' => '2026-05-10']);
    Contract::factory()->fixedTerm()->create(['hiring_date' => '2026-01-01', 'end_date' => '2026-07-05']);
    Contract::factory()->fixedTerm()->create(['hiring_date' => '2026-01-01', 'end_date' => '2026-08-10']);
    Contract::factory()->fixedTerm()->create(['hiring_date' => '2026-01-01', 'end_date' => '2026-12-31']);

    $indicators = new HumanResourcesIndicators($period);
    $staff = $indicators->staffSummary();
    $contracts = $indicators->contractSummary();

    // Planta con contrato el 01/06: 3 + 1 retirado en junio + 3 a término fijo = 7; el 30/06: 3 + 1 ingreso + 3 = 7.
    expect($staff['hires'])->toBe(1)
        ->and($staff['retirements'])->toBe(1)
        ->and($staff['turnover'])->toBe(14.3)
        ->and($contracts['expiring'])->toBe(2)
        ->and($contracts['expiring_soon'])->toBe(1)
        ->and($contracts['without_social_security'])->toBe(7)
        ->and($indicators->expiringList()[0]['days'])->toBe(20)
        ->and($indicators->retirementReasons())->toBe(['labels' => ['RENUNCIA VOLUNTARIA'], 'values' => [1]])
        ->and($indicators->contractsByType()['labels'])->toBe([ContractType::FixedTerm->label(), ContractType::Indefinite->label()]);
});

it('cuenta los activos sin contrato, la seguridad social vigente, la composición y los cumpleaños del mes', function (): void {
    $this->seed(HrCatalogSeeder::class);

    $withContract = Employee::factory()->create(['birth_date' => '1990-06-20', 'gender' => 'F']);
    $contract = Contract::factory()->create(['employee_id' => $withContract->id, 'hiring_date' => '2020-01-01']);
    ContractNovelty::factory()->create(['contract_id' => $contract->id, 'starts_on' => '2020-01-01', 'ends_on' => null]);
    $withoutContract = Employee::factory()->create(['birth_date' => '2004-03-01', 'gender' => 'M']);
    Employee::factory()->inactive()->create(['birth_date' => '1980-06-01']);
    AcademicRecord::factory()->create(['employee_id' => $withContract->id, 'education_level' => 'Profesional']);
    AcademicRecord::factory()->create(['employee_id' => $withContract->id, 'education_level' => 'Secundaria']);
    AcademicRecord::factory()->create(['employee_id' => $withContract->id, 'education_level' => 'Curso o diplomado']);

    $indicators = new HumanResourcesIndicators(new IndicatorPeriod(2026, 0));

    expect($indicators->staffSummary()['active'])->toBe(2)
        ->and($indicators->contractSummary()['without_contract'])->toBe(1)
        ->and($indicators->contractSummary()['without_social_security'])->toBe(0)
        ->and($indicators->byAgeRange())->toBe(['labels' => ['Menos de 25', '25 a 34', '35 a 44', '45 a 54', '55 o más'], 'values' => [1, 0, 1, 0, 0]])
        ->and($indicators->seniorityRanges())->toBe(['labels' => ['Menos de 1 año', '1 a 3 años', '3 a 5 años', '5 a 10 años', 'Más de 10 años', 'Sin contrato'], 'values' => [0, 0, 0, 1, 0, 1]])
        ->and($indicators->educationLevels())->toBe(['labels' => ['Profesional', 'Sin registro'], 'values' => [1, 1]])
        ->and($indicators->birthdayMonth())->toBe(6)
        ->and(array_column($indicators->birthdays(), 'id'))->toBe([$withContract->id])
        ->and($indicators->birthdays()[0]['age'])->toBe(36)
        ->and($withoutContract->exists)->toBeTrue();
});

it('resume las evaluaciones del período por nivel y cuenta los activos sin evaluación en el año', function (): void {
    $evaluated = Employee::factory()->create();
    Employee::factory()->create();
    Evaluation::factory()->create(['employee_id' => $evaluated->id, 'evaluated_on' => '2026-06-05', 'result' => 4.5, 'interpretation' => 'Satisfactorio', 'interpretation_color' => EvaluationLevelColor::Success]);
    Evaluation::factory()->create(['employee_id' => $evaluated->id, 'evaluated_on' => '2026-06-10', 'result' => 3.5]);
    Evaluation::factory()->create(['employee_id' => $evaluated->id, 'evaluated_on' => '2026-05-10', 'result' => 3.0]);

    $indicators = new HumanResourcesIndicators(new IndicatorPeriod(2026, 6));
    $summary = $indicators->evaluationSummary();

    expect($summary['count'])->toBe(2)
        ->and($summary['average'])->toBe(4.0)
        ->and($summary['count_change'])->toBe(100)
        ->and($summary['without_evaluation'])->toBe(1)
        ->and($indicators->evaluationsByLevel()['colors'])->toBe(['success', 'warning']);
});

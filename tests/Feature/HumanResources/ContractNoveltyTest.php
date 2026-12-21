<?php

use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Modules\HumanResources\App\Enums\ArlRiskLevel;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Livewire\Contracts\ContractNoveltyFormModal;
use Modules\HumanResources\App\Livewire\Contracts\ContractNoveltyList;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Support\NoveltyEntryPdf;
use Modules\HumanResources\Database\Seeders\HrCatalogSeeder;

beforeEach(function (): void {
    $this->seed(HrCatalogSeeder::class);
});

/** Usuario con toda la línea de contratos (incluye novedades) y los datos sensibles de empleados. */
function noveltyUser(array $extra = []): object
{
    return userWith(['employee-contracts-read', 'employee-contracts-create', 'employee-contracts-update', 'employee-contracts-delete',
        'employee-contracts-reverse', 'employees-read', 'employees-process', ...$extra]);
}

/** Llena las afiliaciones del modal con opciones sembradas. */
function fillSocialSecurity(object $component): object
{
    return $component
        ->set('form.eps', 'Nueva EPS')
        ->set('form.pension_fund', 'Colpensiones')
        ->set('form.severance_fund', 'Porvenir')
        ->set('form.arl', 'Positiva')
        ->set('form.arl_risk_level', ArlRiskLevel::I->value);
}

it('muestra la seguridad social y novedades en el detalle del contrato', function (): void {
    $novelty = ContractNovelty::factory()->create(['eps' => 'EPS DE PRUEBA']);

    $this->actingAs(userWith(['employee-contracts-read']))->get(route('employee-contracts.show', $novelty->contract))
        ->assertOk()->assertSee('Seguridad social y novedades')->assertSee('EPS DE PRUEBA');
});

it('agrega la primera novedad con los datos del contrato propuestos desde el ingreso', function (): void {
    $contract = Contract::factory()->create(['hiring_date' => '2026-02-01', 'salary' => 2500000]);

    $component = Livewire::actingAs(noveltyUser())->test(ContractNoveltyFormModal::class, ['contractId' => $contract->id])
        ->call('openCreate')
        ->assertSet('form.starts_on', '2026-02-01')
        ->assertSet('form.position_id', (string) $contract->position_id)
        ->assertSet('form.salary', '2500000');

    fillSocialSecurity($component)->call('save')->assertHasNoErrors()->assertDispatched('contract-novelty-saved');

    $novelty = ContractNovelty::query()->sole();
    expect($novelty->position_name)->toBe($contract->position_name)
        ->and($novelty->eps)->toBe('Nueva EPS')
        ->and($novelty->arl_risk_level)->toBe(ArlRiskLevel::I)
        ->and($novelty->ends_on)->toBeNull();
});

it('no cierra la novedad vigente: avisa y pide corregirla antes de registrar otra', function (): void {
    $contract = Contract::factory()->create(['hiring_date' => '2026-02-01']);
    $current = ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-02-01', 'ends_on' => null]);

    $component = Livewire::actingAs(noveltyUser())->test(ContractNoveltyFormModal::class, ['contractId' => $contract->id])
        ->call('openCreate')
        ->assertSet('form.eps', $current->eps)
        ->set('form.starts_on', '2026-06-01');

    fillSocialSecurity($component)->call('save')->assertHasErrors('form.starts_on');

    expect(ContractNovelty::query()->count())->toBe(1)
        ->and($current->fresh()->ends_on)->toBeNull()
        ->and($component->errors()->first('form.starts_on'))->toContain('corrígela con su fecha de fin');

    // Corregida la anterior con su fin, la nueva sí se registra.
    $current->update(['ends_on' => '2026-05-31']);
    $component->call('save')->assertHasNoErrors();

    expect(ContractNovelty::query()->count())->toBe(2);
});

it('no admite vigencias antes del ingreso, con fin anterior al inicio ni cruzadas con otra cerrada', function (): void {
    $contract = Contract::factory()->create(['hiring_date' => '2026-02-01']);
    ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-02-01', 'ends_on' => '2026-05-31']);

    $component = fillSocialSecurity(Livewire::actingAs(noveltyUser())->test(ContractNoveltyFormModal::class, ['contractId' => $contract->id])
        ->call('openCreate'));

    $component->set('form.starts_on', '2026-01-15')->call('save')->assertHasErrors('form.starts_on');
    $component->set('form.starts_on', '2026-07-01')->set('form.ends_on', '2026-06-01')->call('save')->assertHasErrors('form.ends_on');
    $component->set('form.starts_on', '2026-05-01')->set('form.ends_on', '')->call('save')->assertHasErrors('form.starts_on');

    expect($component->errors()->first('form.starts_on'))->toContain('Se cruza con la novedad del 01/02/2026 – 31/05/2026');
});

it('deja en consulta las novedades de un contrato terminado y exige datos sensibles para agregar', function (): void {
    $terminated = Contract::factory()->terminated()->create();
    $novelty = ContractNovelty::factory()->for($terminated)->create();
    $user = noveltyUser();

    expect($user->can('create', [ContractNovelty::class, $terminated]))->toBeFalse()
        ->and($user->can('update', $novelty))->toBeFalse()
        ->and($user->can('delete', $novelty))->toBeFalse();

    $active = Contract::factory()->create();
    $withoutSensitive = userWith(['employee-contracts-read', 'employee-contracts-create', 'employee-contracts-update']);

    expect($withoutSensitive->can('create', [ContractNovelty::class, $active]))->toBeFalse();

    Livewire::actingAs($withoutSensitive)->test(ContractNoveltyFormModal::class, ['contractId' => $active->id])
        ->call('openCreate')->assertForbidden();
});

it('al editar sin datos sensibles conserva el salario sin mostrarlo', function (): void {
    $novelty = ContractNovelty::factory()->create(['salary' => 3100000]);
    $user = userWith(['employee-contracts-read', 'employee-contracts-update']);

    Livewire::actingAs($user)->test(ContractNoveltyFormModal::class, ['contractId' => $novelty->contract_id])
        ->call('openEdit', $novelty->id)
        ->assertSet('form.salary', null)
        ->set('form.eps', 'Sanitas')
        ->call('save')->assertHasNoErrors();

    expect($novelty->fresh())->salary->toBe(3100000)->eps->toBe('Sanitas');

    Livewire::actingAs($user)->test(ContractNoveltyList::class, ['contractId' => $novelty->contract_id])
        ->assertDontSee('$ 3.100.000');
});

it('no restaura una novedad eliminada que se cruza con otra vigente', function (): void {
    $contract = Contract::factory()->create(['hiring_date' => '2026-02-01']);
    $old = ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-02-01', 'ends_on' => null]);
    $old->delete();
    ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-02-01', 'ends_on' => null]);

    expect(noveltyUser()->can('restore', $old->fresh()))->toBeFalse();
});

it('genera la novedad de ingreso con el empleado, el contrato y la seguridad social, firmada por el coordinador', function (): void {
    $settings = app(CompanySettings::class);
    $settings->legal_name = 'EMPRESA FICTICIA S.A.S.';
    $settings->save();

    $contract = Contract::factory()->create(['hiring_date' => '2026-02-01', 'salary' => 2800000]);
    ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-02-01', 'ends_on' => '2026-05-31', 'eps' => 'EPS DEL INGRESO',
        'arl_risk_level' => ArlRiskLevel::II, 'severance_fund' => null]);
    ContractNovelty::factory()->for($contract)->create(['starts_on' => '2026-06-01', 'eps' => 'EPS POSTERIOR']);

    $html = view('humanresources::pdf.novelties.entry', NoveltyEntryPdf::data($contract))->render();

    expect($html)->toContain('Reporte de novedad de ingreso del funcionario')
        ->toContain(e($contract->employee->fullName()))
        ->toContain('EPS DEL INGRESO')->not->toContain('EPS POSTERIOR')
        ->toContain('Riesgo II - 1,044 %')
        ->toContain('Sin fondo de cesantías')
        ->toContain('$ 2.800.000')
        ->toContain('01/02/2026')
        ->toContain('COORDINADOR DE TALENTO HUMANO')
        ->toContain('EMPRESA FICTICIA S.A.S.')
        ->not->toContain('COODESCOR');

    expect(NoveltyEntryPdf::render($contract))->toStartWith('%PDF');
});

it('descarga la novedad de ingreso solo con datos sensibles', function (): void {
    $contract = Contract::factory()->create();

    Livewire::actingAs(userWith(['employee-contracts-read']))->test('humanresources::pages.contract-show', ['contract' => $contract])
        ->call('downloadEntryPdf')->assertForbidden();

    Livewire::actingAs(noveltyUser())->test('humanresources::pages.contract-show', ['contract' => $contract])
        ->call('downloadEntryPdf')->assertFileDownloaded(NoveltyEntryPdf::fileName($contract));
});

it('una novedad cuenta como uso del cargo', function (): void {
    $novelty = ContractNovelty::factory()->create();
    $admin = actingAsAdmin();
    $position = HrCharacteristicOption::factory()->position()->create();
    $novelty->update(['position_id' => $position->id]);

    expect($admin->can('delete', $position))->toBeFalse();
});

it('limpia los filtros de las novedades sin perder el contrato (listado sin filtros)', function (): void {
    $novelty = ContractNovelty::factory()->create(['eps' => 'EPS DE PRUEBA']);

    Livewire::actingAs(noveltyUser())->test(ContractNoveltyList::class, ['contractId' => $novelty->contract_id])
        ->call('resetFilters')
        ->assertSet('contractId', $novelty->contract_id)
        ->assertSee('EPS DE PRUEBA');
});

it('la novedad de ingreso cabe en una sola hoja y escribe el período de prueba y el tipo como el formato', function (): void {
    $contract = Contract::factory()->create(['contract_type' => ContractType::FixedTerm, 'hiring_date' => '2026-02-01', 'end_date' => '2026-07-31', 'probation_days' => 60]);
    ContractNovelty::factory()->create(['contract_id' => $contract->id, 'starts_on' => '2026-02-01']);

    $pdf = NoveltyEntryPdf::render($contract);

    expect(preg_match_all('/\/Type\s*\/Page[^s]/', $pdf))->toBe(1)
        ->and(NoveltyEntryPdf::probationLabel(60))->toBe('2 meses')
        ->and(NoveltyEntryPdf::probationLabel(30))->toBe('1 mes')
        ->and(NoveltyEntryPdf::probationLabel(45))->toBe('45 días')
        ->and(NoveltyEntryPdf::contractTitle(ContractType::Indefinite))->toBe('Contrato individual de trabajo a término indefinido')
        ->and(NoveltyEntryPdf::generatedOn(CarbonImmutable::parse('2026-12-16')))->toBe('miércoles, 16 de diciembre de 2026');
});

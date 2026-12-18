<?php

use App\Enums\ProviderScope;
use App\Models\Holiday;
use App\Models\Process;
use App\Models\Role;
use App\Models\User;
use App\Settings\CompanySettings;
use App\Support\BusinessRulesSummary;
use App\Support\PermissionCatalog;
use Database\Seeders\ProcessSeeder;
use Livewire\Livewire;
use Modules\HumanResources\App\Models\EvaluationLevel;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\Database\Seeders\EvaluationLevelSeeder;

it('solo el rol Administrador abre las reglas de negocio', function (): void {
    $this->actingAs(actingAsAdmin())->get(route('business-rules.index'))->assertOk()->assertSee('Reglas de negocio');

    // Tener todos los permisos sin el rol no basta: la pantalla es por rol.
    $other = userWith(collect(PermissionCatalog::MODULES)->keys()->flatMap(fn ($module) => PermissionCatalog::allForModule($module))->all());
    $this->actingAs($other)->get(route('business-rules.index'))->assertForbidden();
});

it('muestra quién verifica y aprueba el FO-300-01', function (): void {
    $this->seed(ProcessSeeder::class);
    $admin = actingAsAdmin();
    $position = HrCharacteristicOption::factory()->position()->create(['name' => 'Analista de Contratación']);
    app(CompanySettings::class)->fill(['provider_verifier_positions' => ['administrative' => [$position->id], 'commercial' => []]])->save();

    $verifier = assignPosition(User::factory()->create(['name' => 'Laura', 'lastname' => 'Verificadora'])
        ->givePermissionTo('administrative-providers-process'), $position->id);
    $director = User::factory()->create(['name' => 'Pedro', 'lastname' => 'Director']);
    Process::named(ProviderScope::Administrative->processName())->update(['director_id' => $director->id]);

    $rules = collect(app(BusinessRulesSummary::class)->sections())->firstWhere('key', 'providers')['rules'];
    $byLabel = collect($rules)->keyBy('label');

    expect($byLabel['Verifican (proveedores administrativos)']['lines'])->toContain($verifier->fullName())
        ->and($byLabel['Verifican (proveedores administrativos)']['lines'])->not->toContain($admin->fullName())
        ->and($byLabel['Verifican (proveedores administrativos)']['hint'])->toContain('Analista de Contratación')
        ->and($byLabel['Aprueban (proveedores administrativos)']['lines'])->toBe(['Pedro Director']);
});

it('alerta lo que falta configurar', function (): void {
    actingAsAdmin();
    app(CompanySettings::class)->fill(['compliance_officer_id' => null, 'compliance_alternate_officer_id' => null, 'minimum_wages' => []])->save();

    $messages = collect(app(BusinessRulesSummary::class)->alerts())->pluck('message');

    expect($messages->implode(' '))->toContain('oficial de cumplimiento')
        ->toContain('SMMLV de '.now()->year)
        ->toContain('festivos cargados para '.now()->year)
        ->toContain('proceso Gerencia');

    Holiday::factory()->create(['date' => now()->startOfYear()->addDays(10)]);
    expect(collect(app(BusinessRulesSummary::class)->alerts())->pluck('message')->implode(' '))->not->toContain('festivos cargados');
});

it('la página muestra los bloques y las alertas', function (): void {
    Livewire::actingAs(actingAsAdmin())->test('pages::business-rules')
        ->assertSee('Proveedores (FO-300-01)')->assertSee('Requisiciones')->assertSee('Órdenes de compra')
        ->assertSee('Días hábiles')->assertSee('Talento Humano')->assertSee('Accesos')->assertSee('Alertas de configuración');
});

it('el menú lateral muestra el enlace solo al Administrador', function (): void {
    $this->actingAs(actingAsAdmin())->get(route('dashboard'))->assertSee(route('business-rules.index'));
    $this->actingAs(userWith('company-settings-read'))->get(route('dashboard'))->assertDontSee(route('business-rules.index'));
    expect(Role::ADMINISTRATOR)->toBe('Administrador');
});

it('muestra los niveles de evaluación y alerta los resultados sin nivel', function (): void {
    $this->seed(EvaluationLevelSeeder::class);
    $summary = app(BusinessRulesSummary::class);

    $block = collect($summary->sections())->firstWhere('key', 'human-resources');
    expect($block['rules'][0]['lines'])->toBe(['Crítica: 1.00 – 2.99', 'Aceptable: 3.00 – 4.00', 'Satisfactorio: 4.01 – 5.00'])
        ->and(collect($summary->alerts())->pluck('route'))->not->toContain('evaluation-levels.index');

    EvaluationLevel::query()->where('name', 'Aceptable')->update(['status' => 'inactive']);

    expect(collect(app(BusinessRulesSummary::class)->alerts())->pluck('route'))->toContain('evaluation-levels.index');
});

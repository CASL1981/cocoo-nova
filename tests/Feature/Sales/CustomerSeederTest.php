<?php

use App\Enums\PersonType;
use App\Enums\RiskLevel;
use App\Models\GeographicLocation;
use App\Models\User;
use Livewire\Livewire;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\Database\Seeders\CustomerSeeder;

/**
 * Carga inicial de clientes (hojas sales_customers y sales_customer_shareholders de DB.xlsx) con datos ficticios.
 */
beforeEach(function (): void {
    $colombia = GeographicLocation::factory()->create(['code' => 'CO', 'name' => 'Colombia']);
    $department = GeographicLocation::factory()->department($colombia)->create(['code' => '23', 'name' => 'Córdoba']);
    $this->city = GeographicLocation::factory()->city($department)->create(['code' => '23001', 'name' => 'Montería']);
});

/** Fila de la hoja sales_customers con los valores indicados. */
function customerSheetRow(array $values = []): array
{
    return [
        'identificacion' => '900111222', 'tipo_persona' => 'Jurídica', 'tipo_documento' => 'NIT', 'nombre_razon_social' => 'IPS DE PRUEBA SAS',
        'estado' => 'Activo', 'asociado' => 'NO', 'pep' => 'NO', 'vinculado_por' => 'Vendedor', 'nombre_vinculador' => 'Vendedora Ficticia',
        'segmento_comercial' => 'Ambulatorio', 'listado_precio' => null, 'canal' => null, 'fecha_vinculacion' => '2015-03-10',
        'correo' => 'gerencia@ips.test; otro@ips.test', 'telefono' => '3001112233', 'direccion' => 'Calle 1 # 2-3', 'municipio' => '23001 - Montería',
        'representante_legal' => 'Ana Ficticia', 'identificacion_rl' => '10.203.040',
        'contacto_pedidos' => 'Luis Compras', 'telefono_pedidos' => '3002223344', 'correo_pedidos' => 'compras@ips.test',
        'contacto_pedidos_2' => 'Ana Ficticia', 'telefono_pedidos_2' => null, 'correo_pedidos_2' => 'gerencia@ips.test',
        'correo_facturacion' => 'factura@ips.test', 'recepcion_pedidos' => 'Días: Según necesidad · Horario: 8 a 12',
        'actualizacion_2026' => '2026-05-14', 'actualizacion_2025' => '08/07/2025', 'actualizacion_2024' => null,
        'actualizacion_2023' => '2023-03-31', 'actualizacion_2022' => null, 'actualizacion_2021' => null,
        ...$values,
    ];
}

it('crea el formato 2026 aprobado y vigente con contactos, socios sin porcentaje y años anteriores', function (): void {
    $seller = User::factory()->create(['name' => 'Vendedora María', 'lastname' => 'Ficticia Ríos']);
    $warnings = app(CustomerSeeder::class)->load([2 => customerSheetRow()], [
        2 => ['identificacion_cliente' => '900111222', 'tipo_documento' => 'CC', 'identificacion' => '55667788', 'nombre' => 'Socio Uno', 'porcentaje' => null],
        3 => ['identificacion_cliente' => '900111222', 'tipo_documento' => 'NIT', 'identificacion' => '800999888', 'nombre' => 'Inversiones Ficticias', 'porcentaje' => null],
    ]);

    $customer = Customer::with(['currentVersion.contacts', 'currentVersion.shareholders', 'legacyUpdates'])->sole();
    $version = $customer->currentVersion;

    expect($warnings)->toBe([])
        ->and($customer->status)->toBe(CustomerStatus::Active)
        ->and($customer->linked_by)->toBe(CustomerLinkedBy::Seller)
        ->and($customer->linker_name)->toBe('Vendedora Ficticia')
        ->and($customer->seller_id)->toBe($seller->id)
        ->and($customer->email)->toBe('gerencia@ips.test')
        ->and($customer->municipality_id)->toBe($this->city->id)
        ->and($customer->price_list)->toBeNull()
        ->and($customer->risk_level)->toBe(RiskLevel::Low)
        ->and($customer->next_update_on->toDateString())->toBe('2027-05-14')
        ->and($version->status)->toBe(CustomerVersionStatus::Approved)
        ->and($version->request_type)->toBe(CustomerRequestType::Update)
        ->and($version->created_at->toDateString())->toBe('2026-05-14')
        ->and($version->legal_representative_identification)->toBe('10203040')
        ->and($version->contacts->pluck('role')->all())->toEqualCanonicalizing([CustomerContactRole::OrdersPrimary, CustomerContactRole::OrdersSecondary, CustomerContactRole::Billing])
        ->and($version->shareholders)->toHaveCount(2)
        ->and($version->shareholders->pluck('ownership_percentage')->filter()->all())->toBe([])
        ->and($customer->legacyUpdates->pluck('year')->all())->toBe([2025, 2023]);
});

it('es idempotente: no repite el formato ni los socios y una celda vacía no borra lo diligenciado', function (): void {
    $seeder = app(CustomerSeeder::class);
    $shareholders = [2 => ['identificacion_cliente' => '900111222', 'tipo_documento' => 'CC', 'identificacion' => '55667788', 'nombre' => 'Socio Uno', 'porcentaje' => null]];
    $seeder->load([2 => customerSheetRow()], $shareholders);
    Customer::query()->update(['price_list' => 'Lista general', 'channel' => 'institutional']);

    app(CustomerSeeder::class)->load([2 => customerSheetRow()], $shareholders);

    $customer = Customer::query()->sole();
    expect($customer->versions()->count())->toBe(1)
        ->and($customer->currentVersion->shareholders()->count())->toBe(1)
        ->and($customer->legacyUpdates()->count())->toBe(2)
        ->and($customer->price_list)->toBe('Lista general');
});

it('sin fecha 2026 deja el cliente sin formato digital, con su historial; los inactivos y asociados se respetan', function (): void {
    $warnings = app(CustomerSeeder::class)->load([
        2 => customerSheetRow(['actualizacion_2026' => null]),
        3 => customerSheetRow(['identificacion' => '1067000111', 'tipo_persona' => 'Natural', 'tipo_documento' => 'CC', 'nombre_razon_social' => 'PEDRO FICTICIO',
            'estado' => 'Inactivo', 'vinculado_por' => 'Empresa', 'actualizacion_2026' => null]),
        4 => customerSheetRow(['identificacion' => '800555444', 'asociado' => 'SI', 'nombre_razon_social' => 'ESE ASOCIADA']),
        5 => customerSheetRow(['identificacion' => '', 'nombre_razon_social' => 'SIN IDENTIFICACIÓN']),
    ], [2 => ['identificacion_cliente' => '900111222', 'tipo_documento' => 'CC', 'identificacion' => '1', 'nombre' => 'Socio', 'porcentaje' => null]]);

    $legacy = Customer::where('identification', '900111222')->sole();
    $natural = Customer::where('identification', '1067000111')->sole();
    $associate = Customer::where('identification', '800555444')->sole();

    expect($legacy->current_version_id)->toBeNull()
        ->and($legacy->status)->toBe(CustomerStatus::Active)
        ->and($legacy->legacyUpdates()->count())->toBe(2)
        ->and($natural->status)->toBe(CustomerStatus::Inactive)
        ->and($natural->person_type)->toBe(PersonType::Natural)
        ->and($natural->risk_level)->toBe(RiskLevel::Medium)
        ->and($natural->linker_name)->toBeNull()
        ->and($associate->is_pep)->toBeTrue()
        ->and($associate->risk_level)->toBe(RiskLevel::High)
        ->and($associate->currentVersion->is_pep)->toBeTrue()
        ->and(Customer::count())->toBe(3)
        ->and($warnings)->toHaveCount(3)
        ->and(implode(' ', $warnings))->toContain('fila 5')->toContain('Socios de 900111222 no cargados')->toContain('no coincide con un solo vendedor');

    // Un cliente de la carga inicial no se elimina (solo se inactiva) y su detalle muestra el historial.
    $user = userWith(['customers-read', 'customers-delete', 'customers-toggle']);
    expect($user->can('delete', $legacy))->toBeFalse()
        ->and($user->can('toggle', $legacy))->toBeTrue();

    Livewire::actingAs($user)->test('sales::pages.customer-show', ['customer' => $legacy->id])
        ->assertSee('Sin formato digital')
        ->assertSee('2025, 2023');

    Livewire::actingAs($user)->test('sales::pages.customer-index')
        ->assertSee('Último 2025')
        ->set('filterForm', 'current')
        ->assertSee('ESE ASOCIADA')
        ->assertDontSee('PEDRO FICTICIO');
});

it('deja sin vendedor y avisa cuando el nombre no coincide con un solo vendedor activo', function (): void {
    User::factory()->create(['name' => 'Vendedora', 'lastname' => 'Ficticia Uno']);
    User::factory()->create(['name' => 'Vendedora', 'lastname' => 'Ficticia Dos']);

    $warnings = app(CustomerSeeder::class)->load([2 => customerSheetRow(['actualizacion_2026' => null]), 3 => customerSheetRow(['identificacion' => '900111333', 'actualizacion_2026' => null])]);

    expect(Customer::query()->whereNotNull('seller_id')->count())->toBe(0)
        ->and(Customer::query()->where('linker_name', 'Vendedora Ficticia')->count())->toBe(2)
        ->and(collect($warnings)->filter(fn (string $warning) => str_contains($warning, 'no coincide con un solo vendedor'))->count())->toBe(1);
});

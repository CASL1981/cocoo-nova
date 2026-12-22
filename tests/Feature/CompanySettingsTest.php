<?php

use App\Models\User;
use App\Settings\CompanySettings;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('niega el acceso sin permiso', function (): void {
    $this->actingAs(userWith())
        ->get(route('company-settings.index'))
        ->assertForbidden();
});

it('muestra los datos iniciales de la empresa con permiso de lectura', function (): void {
    $this->actingAs(userWith('company-settings-read'))
        ->get(route('company-settings.index'))
        ->assertOk()
        ->assertSee('COODESCOR')
        ->assertSee('812001561');
});

it('no permite editar con solo permiso de lectura', function (): void {
    Livewire::actingAs(userWith('company-settings-read'))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->assertForbidden();
});

it('actualiza los datos y el logo de la empresa', function (): void {
    Storage::fake('public');

    Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->assertSet('form.legal_name', 'COODESCOR')
        ->set('form.legal_name', 'Cooperativa de Prueba')
        ->set('form.nit', '812001561-1')
        ->set('form.city', 'Montería')
        ->set('form.email', 'contacto@example.com')
        ->set('logo', UploadedFile::fake()->image('logo.png'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('show', false)
        ->assertSee('Cooperativa de Prueba');

    $settings = app(CompanySettings::class)->refresh();

    expect($settings->legal_name)->toBe('Cooperativa de Prueba')
        ->and($settings->nit)->toBe('812001561-1')
        ->and($settings->city)->toBe('Montería')
        ->and($settings->logo_path)->not->toBeNull();

    Storage::disk('public')->assertExists($settings->logo_path);
});

it('quita el logo y borra el archivo anterior', function (): void {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('logo.png')->store('company', 'public');
    $settings = app(CompanySettings::class);
    $settings->logo_path = $path;
    $settings->save();

    Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->set('removeLogo', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(app(CompanySettings::class)->refresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('valida el NIT, el correo y el tipo de logo', function (): void {
    Storage::fake('public');

    Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->set('form.nit', '81200A')
        ->set('form.email', 'no-es-correo')
        ->call('save')
        ->assertHasErrors(['form.nit', 'form.email']);

    Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->set('logo', UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['logo']);
});

it('guarda el oficial de cumplimiento suplente, distinto del principal', function (): void {
    $principal = User::factory()->create();
    $alternate = User::factory()->create(['name' => 'MARIA', 'lastname' => 'SUPLENTE']);

    Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->call('openEdit')
        ->call('selectUser', (string) $principal->id)
        ->call('selectAlternateUser', (string) $principal->id)
        ->call('save')
        ->assertHasErrors(['form.compliance_alternate_officer_id' => 'different'])
        ->call('selectAlternateUser', (string) $alternate->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('MARIA SUPLENTE');

    expect(app(CompanySettings::class)->refresh()->complianceOfficerIds())->toBe([$principal->id, $alternate->id]);
});

it('apaga y enciende el enlace del FO-300-01 para proveedores sin formato aprobado', function (): void {
    expect(app(CompanySettings::class)->provider_invitation_without_approved_form)->toBeTrue();

    $page = Livewire::actingAs(userWith(['company-settings-read', 'company-settings-update']))
        ->test('pages::company-settings')
        ->assertSee('También a proveedores sin FO-300-01 aprobado')
        ->call('openEdit')
        ->set('form.provider_invitation_without_approved_form', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Solo para actualizar un FO-300-01 aprobado');

    expect(app(CompanySettings::class)->refresh()->provider_invitation_without_approved_form)->toBeFalse();

    $page->call('openEdit')->set('form.provider_invitation_without_approved_form', true)->call('save')->assertHasNoErrors();

    expect(app(CompanySettings::class)->refresh()->provider_invitation_without_approved_form)->toBeTrue();
});

// Los datos de personas salen de la hoja company_settings de DB.xlsx (repositorio público: no van en el código).
it('siembra el contacto de la empresa, el representante legal y el oficial de la hoja company_settings', function (): void {
    $sheet = DatabaseWorkbook::exists() && DatabaseWorkbook::hasSheet(CompanySettingsSeeder::SHEET)
        ? collect(DatabaseWorkbook::rows(CompanySettingsSeeder::SHEET))->mapWithKeys(fn (array $row) => [(string) $row['field'] => filled($row['value'] ?? null) ? (string) $row['value'] : null])
        : collect();
    $officer = filled($sheet->get('compliance_officer_identification'))
        ? User::factory()->create(['identification' => $sheet->get('compliance_officer_identification')])
        : null;

    $this->seed(CompanySettingsSeeder::class);

    $settings = app(CompanySettings::class)->refresh();
    expect($settings->address)->toBe('CALLE 28A # 23 03 BRR SAN JOSE')
        ->and($settings->city)->toBe('Montería')
        ->and($settings->phone)->toBe('3146719816')
        ->and($settings->email)->toBe('secretaria@coodescor.org.co')
        ->and($settings->website)->toBe('https://coodescor.org.co')
        ->and($settings->legal_representative_name)->toBe($sheet->get('legal_representative_name'))
        ->and($settings->legal_representative_identification)->toBe($sheet->get('legal_representative_identification'))
        ->and($settings->compliance_officer_id)->toBe($officer?->id)
        ->and($settings->compliance_alternate_officer_id)->toBeNull();
});

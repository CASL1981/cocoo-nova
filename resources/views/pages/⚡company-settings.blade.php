<?php

use App\Actions\Settings\UpdateCompanySettings;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\SearchesActiveUsers;
use App\Livewire\Forms\CompanySettingsForm;
use App\Models\User;
use App\Enums\ProviderScope;
use App\Settings\CompanySettings;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Datos de la empresa (configuración global): los usan formatos, PDF y correos,
 * como la orden de compra FO-400-28. Ver con company-settings-read, editar con -update.
 *
 * Muestra una ficha de solo lectura y edita todo en un modal (CompanySettingsForm).
 * Los valores se guardan en CompanySettings (spatie/laravel-settings, no en una tabla
 * de modelo) a través de UpdateCompanySettings: contacto, logo, oficial de cumplimiento
 * y suplente, SMMLV por año, cargos verificadores de proveedores, aprobación de Gerencia, etc.
 */
new #[Layout('layouts.app')] #[Title('Datos de la empresa')] class extends Component
{
    use ManagesModal, Notifies, SearchesActiveUsers, WithFileUploads;

    public CompanySettingsForm $form;

    // Logo nuevo subido en el modal (temporal hasta guardar); null = conservar el actual.
    public ?TemporaryUploadedFile $logo = null;

    // true = el usuario pidió quitar el logo guardado (UpdateCompanySettings lo borra).
    public bool $removeLogo = false;

    /** Solo consulta: company-settings-read. Editar se autoriza aparte en openEdit()/save(). */
    public function mount(): void
    {
        Gate::authorize('company-settings-read');
    }

    /**
     * Cargos activos de Talento Humano para elegir los verificadores, más los ya elegidos.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function positions(): array
    {
        return HrCharacteristicOption::optionsFor(HrCharacteristic::POSITIONS_CODE);
    }

    /**
     * Nombres de los cargos verificadores configurados para un tipo de proveedor,
     * separados por coma (incluye cargos eliminados para no perder lo configurado).
     * Lista vacía = sin restricción por cargo: verifica cualquiera con el permiso process.
     */
    public function verifierNames(ProviderScope $scope): string
    {
        $ids = $this->settings->verifierPositions($scope);

        return $ids === [] ? 'Cualquier cargo con el permiso de procesar'
            : HrCharacteristicOption::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name')->join(', ');
    }

    /** Cargos que verifican el formato de clientes, o el texto de "sin restricción". */
    public function customerVerifierNames(): string
    {
        $ids = $this->settings->customerVerifierPositions();

        return $ids === [] ? 'Cualquier cargo con el permiso de procesar clientes'
            : HrCharacteristicOption::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name')->join(', ');
    }

    /** Cargos de los vendedores de clientes, o el texto de "sin restricción". */
    public function customerSellerNames(): string
    {
        $ids = $this->settings->customerSellerPositions();

        return $ids === [] ? 'Cualquier usuario activo'
            : HrCharacteristicOption::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name')->join(', ');
    }

    /** Configuración vigente (se vuelve a leer tras guardar con unset($this->settings)). */
    #[Computed]
    public function settings(): CompanySettings
    {
        return app(CompanySettings::class);
    }

    // Segundo buscador del formulario: oficial de cumplimiento suplente.
    public string $alternateUserSearch = '';

    /**
     * Usuarios activos que coinciden con el texto del buscador del suplente (id => etiqueta).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function alternateUserResults(): array
    {
        return $this->activeUserOptions($this->alternateUserSearch);
    }

    /** Oficial de cumplimiento suplente configurado, para mostrarlo en la ficha. */
    #[Computed]
    public function alternateComplianceOfficer(): ?User
    {
        $id = $this->settings->compliance_alternate_officer_id;

        return $id ? User::find($id, ['id', 'name', 'lastname', 'identification']) : null;
    }

    /**
     * Fija el suplente elegido en el buscador y muestra su etiqueta en el campo.
     * Un id inexistente deja el suplente vacío. Solo cambia el formulario: la
     * autorización y la validación ocurren en save().
     */
    public function selectAlternateUser(string $id): void
    {
        $user = User::find((int) $id, ['id', 'name', 'lastname', 'identification']);
        $this->form->compliance_alternate_officer_id = $user?->id;
        $this->alternateUserSearch = $user ? self::userLabel($user) : '';
    }

    /** Quita el oficial de cumplimiento suplente elegido en el formulario. */
    public function clearAlternateComplianceOfficer(): void
    {
        $this->form->compliance_alternate_officer_id = null;
        $this->alternateUserSearch = '';
    }

    /** Oficial de cumplimiento configurado, para mostrarlo en la ficha. */
    #[Computed]
    public function complianceOfficer(): ?User
    {
        $id = $this->settings->compliance_officer_id;

        return $id ? User::find($id, ['id', 'name', 'lastname', 'identification']) : null;
    }

    /**
     * Fija el oficial de cumplimiento principal elegido en el buscador ($userSearch del
     * trait SearchesActiveUsers). Igual que el suplente: solo el formulario, se valida al guardar.
     */
    public function selectUser(string $id): void
    {
        $user = User::find((int) $id, ['id', 'name', 'lastname', 'identification']);
        $this->form->compliance_officer_id = $user?->id;
        $this->userSearch = $user ? self::userLabel($user) : '';
    }

    /** Agrega una fila vacía (año + valor) a la tabla de SMMLV por año del formulario. */
    public function addMinimumWage(): void
    {
        $this->form->addMinimumWage();
    }

    /** Quita la fila de SMMLV en la posición $index (índice del arreglo del formulario). */
    public function removeMinimumWage(int $index): void
    {
        $this->form->removeMinimumWage($index);
    }

    /** Quita el oficial de cumplimiento elegido en el formulario. */
    public function clearComplianceOfficer(): void
    {
        $this->form->compliance_officer_id = null;
        $this->userSearch = '';
    }

    /**
     * Abre el modal de edición (company-settings-update) con los valores vigentes y
     * los buscadores de oficial y suplente ya rellenos con su nombre.
     */
    public function openEdit(): void
    {
        Gate::authorize('company-settings-update');

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setSettings($this->settings);
        $this->userSearch = $this->complianceOfficer ? self::userLabel($this->complianceOfficer) : '';
        $this->alternateUserSearch = $this->alternateComplianceOfficer ? self::userLabel($this->alternateComplianceOfficer) : '';
    }

    /** Limpia formulario, logo temporal, buscadores y errores al abrir o cerrar el modal. */
    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('logo', 'removeLogo', 'userSearch', 'alternateUserSearch');
        $this->resetErrorBag();
    }

    /**
     * Valida y guarda la configuración (company-settings-update).
     * Primero valida el formulario (payload()) y luego el logo: imagen png/jpg/jpeg/webp
     * de máximo 1024 KB (1 MB). Un fallo al escribir registra en el log solo el mensaje
     * de la excepción y se avisa con un toast, dejando el modal abierto para reintentar.
     */
    public function save(UpdateCompanySettings $updateSettings): void
    {
        Gate::authorize('company-settings-update');

        $data = $this->form->payload();
        $this->validate(['logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']]);

        try {
            $updateSettings->execute($data, $this->logo, $this->removeLogo);
        } catch (\Throwable $e) {
            Log::error('company_settings.save_failed', ['error' => $e->getMessage()]);
            $this->toastError('No se pudieron guardar los datos de la empresa. Inténtalo de nuevo.');

            return;
        }

        unset($this->settings, $this->complianceOfficer, $this->alternateComplianceOfficer);
        $this->toastSuccess('Datos de la empresa actualizados');
        $this->closeModal();
    }
};
?>

<div x-data>
    <x-document.header title="Datos de la empresa" icon="bi-building-gear"
                       subtitle="Se usan en formatos, PDF y correos (ej. orden de compra).">
        <x-slot:actions>
            @can('company-settings-update')
                <button type="button" wire:click="openEdit" class="btn btn-primary btn-sm">
                    <i class="bi bi-pencil-square"></i> Editar
                </button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Identificación" icon="bi-building">
            <x-document.field label="Razón social" :value="$this->settings->legal_name" />
            <x-document.field label="NIT" :value="$this->settings->nit" />
            <x-document.field label="Logo">
                @if ($this->settings->logoUrl())
                    <img src="{{ $this->settings->logoUrl() }}" alt="Logo de la empresa" class="img-fluid" style="max-height: 4rem;">
                @else
                    <span class="text-body-secondary">-</span>
                @endif
            </x-document.field>
        </x-document.section>

        <x-document.section title="Contacto" icon="bi-telephone">
            <x-document.field label="Dirección" :value="$this->settings->address" />
            <x-document.field label="Ciudad" :value="$this->settings->city" />
            <x-document.field label="Teléfono" :value="$this->settings->phone" />
            <x-document.field label="Correo" :value="$this->settings->email" />
            <x-document.field label="Sitio web" :value="$this->settings->website" />
        </x-document.section>

        <x-document.section title="Representante legal" icon="bi-person-badge">
            <x-document.field label="Nombre" :value="$this->settings->legal_representative_name" />
            <x-document.field label="Cédula" :value="$this->settings->legal_representative_identification" />
            <x-document.field label="Expedida en" :value="$this->settings->legal_representative_expedition_place" />
            <x-document.field label="Cargo" :value="$this->settings->legal_representative_title" />
        </x-document.section>

        <x-document.section title="Cumplimiento" icon="bi-shield-check">
            <x-document.field label="Oficial de cumplimiento" :value="$this->complianceOfficer?->fullName()" />
            <x-document.field label="Suplente" :value="$this->alternateComplianceOfficer?->fullName()" />
        </x-document.section>

        <x-document.section title="Revisión del FO-300-01" icon="bi-pen">
            <x-document.field label="Aprobación de Gerencia (PEP)" :value="$this->settings->managementApprovalMode()->label()" />
            <x-document.field label="Verifican proveedores administrativos" :value="$this->verifierNames(ProviderScope::Administrative)" />
            <x-document.field label="Verifican proveedores comerciales" :value="$this->verifierNames(ProviderScope::Commercial)" />
            <x-document.field label="Enlace del proveedor" id="company-invitation-mode"
                              :value="$this->settings->provider_invitation_without_approved_form ? 'También a proveedores sin FO-300-01 aprobado' : 'Solo para actualizar un FO-300-01 aprobado'" />
        </x-document.section>

        @php
            $year = (int) now()->year;
            $wage = $this->settings->minimumWage($year);
        @endphp
        <x-document.section title="Revisión del formato de clientes" icon="bi-person-check" id="company-customer-section">
            <x-document.field label="Aprobación de Gerencia (PEP y asociados)" :value="$this->settings->customerManagementApprovalMode()->label()" />
            <x-document.field label="Verifican clientes" :value="$this->customerVerifierNames()" />
            <x-document.field label="Vendedores (cargos)" :value="$this->customerSellerNames()" />
            <x-document.field label="Enlace del cliente"
                              :value="$this->settings->customer_invitation_without_approved_form ? 'También a clientes sin formato aprobado' : 'Solo para actualizar un formato aprobado'" />
        </x-document.section>

        <x-document.section title="Órdenes de compra" icon="bi-truck" id="company-purchase-section">
            <x-document.field label="Sitio de entrega" :value="$this->settings->purchaseDeliveryPlace()" />
            <x-document.field label="Tiempo de entrega" :value="$this->settings->purchase_delivery_time" />
        </x-document.section>

        <x-document.section title="Proveedores (FO-300-01)" icon="bi-cash-coin">
            <x-document.field label="SMMLV {{ $year }}" :value="$wage ? '$ '.number_format($wage, 0, ',', '.') : 'Sin configurar'" />
            <x-document.field label="Tope sin FO-300-01"
                              :value="$wage ? $this->settings->provider_form_wage_multiplier.' SMMLV = $ '.number_format($wage * $this->settings->provider_form_wage_multiplier, 0, ',', '.') : null" />
        </x-document.section>
    </x-document.header>

    <x-modal wire-model="show" title="Editar datos de la empresa" subtitle="Configuración global" icon="bi-building-gear">
        <div class="modal-body">
            <x-forms.section title="Identificación" icon="bi-building">
                <div class="col-md-8"><x-forms.input name="form.legal_name" id="company-legal-name" label="Razón social" required /></div>
                <div class="col-md-4"><x-forms.input name="form.nit" id="company-nit" label="NIT" required hint="Ej. 812001561-1" /></div>
                <div class="col-12">
                    <x-forms.field id="company-logo" name="logo" label="Logo" hint="PNG, JPG o WEBP, máximo 1 MB.">
                        <input id="company-logo" type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp"
                               @class(['form-control', 'is-invalid' => $errors->has('logo')])>
                    </x-forms.field>
                    @if ($this->settings->logo_path && ! $logo)
                        <div class="form-check mt-2">
                            <input id="company-remove-logo" type="checkbox" wire:model="removeLogo" class="form-check-input">
                            <label for="company-remove-logo" class="form-check-label">Quitar el logo actual</label>
                        </div>
                    @endif
                </div>
            </x-forms.section>

            <x-forms.section title="Contacto" icon="bi-telephone">
                <div class="col-md-8"><x-forms.input name="form.address" id="company-address" label="Dirección" /></div>
                <div class="col-md-4"><x-forms.input name="form.city" id="company-city" label="Ciudad" /></div>
                <div class="col-md-4"><x-forms.input name="form.phone" id="company-phone" label="Teléfono" /></div>
                <div class="col-md-4"><x-forms.input name="form.email" id="company-email" label="Correo" type="email" /></div>
                <div class="col-md-4"><x-forms.input name="form.website" id="company-website" label="Sitio web" type="url" /></div>
            </x-forms.section>

            <x-forms.section title="Órdenes de compra" icon="bi-truck"
                             description="Valores por defecto de cada orden de compra; se pueden cambiar en el borrador. El proveedor entrega en Administrativa.">
                <div class="col-md-8"><x-forms.input name="form.purchase_delivery_place" id="company-delivery-place" label="Sitio de entrega"
                                                      hint="Vacío = la dirección y ciudad de la empresa." /></div>
                <div class="col-md-4"><x-forms.input name="form.purchase_delivery_time" id="company-delivery-time" label="Tiempo de entrega" hint="Ej. 5 días hábiles" /></div>
            </x-forms.section>

            <x-forms.section title="Proveedores (FO-300-01)" icon="bi-cash-coin"
                             description="Una orden, o lo comprado al proveedor en el mes, por encima del tope exige el FO-300-01.">
                <div class="col-md-4">
                    <x-forms.input name="form.provider_form_wage_multiplier" id="company-wage-multiplier" label="Tope (múltiplo del SMMLV)"
                                   type="number" min="1" required />
                </div>
                <div class="col-md-8">
                    <label class="form-label">SMMLV por año<span class="form-required" aria-hidden="true">*</span></label>
                    @error('form.minimum_wages')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @foreach ($form->minimum_wages as $index => $row)
                        <div class="row g-2 mb-2" wire:key="minimum-wage-{{ $index }}">
                            <div class="col-4">
                                <x-forms.input name="form.minimum_wages.{{ $index }}.year" id="company-wage-year-{{ $index }}" type="number" aria-label="Año" />
                            </div>
                            <div class="col-6">
                                <x-forms.input name="form.minimum_wages.{{ $index }}.amount" id="company-wage-amount-{{ $index }}" type="number" min="1" aria-label="SMMLV" />
                            </div>
                            <div class="col-2">
                                <x-tooltip text="Quitar año">
                                    <button type="button" wire:click="removeMinimumWage({{ $index }})" class="btn btn-outline-danger btn-table-icon" aria-label="Quitar año">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </x-tooltip>
                            </div>
                        </div>
                    @endforeach
                    <button type="button" wire:click="addMinimumWage" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar año
                    </button>
                </div>
            </x-forms.section>

            <x-forms.section title="Representante legal" icon="bi-person-badge"
                             description="Firma como empleador los contratos de trabajo de Talento Humano.">
                <div class="col-md-6"><x-forms.input name="form.legal_representative_name" id="company-representative-name" label="Nombre" maxlength="150" /></div>
                <div class="col-md-6"><x-forms.input name="form.legal_representative_title" id="company-representative-title" label="Cargo" maxlength="100" hint="Ej. Gerente" /></div>
                <div class="col-md-6"><x-forms.input name="form.legal_representative_identification" id="company-representative-identification" label="Cédula" maxlength="30" hint="Como se imprime, ej. 12.345.678" /></div>
                <div class="col-md-6"><x-forms.input name="form.legal_representative_expedition_place" id="company-representative-expedition" label="Expedida en" maxlength="100" /></div>
            </x-forms.section>

            <x-forms.section title="Cumplimiento" icon="bi-shield-check"
                             description="Verifican a los proveedores PEP y pueden dejar observaciones a los demás. El suplente tiene las mismas facultades del principal.">
                <div class="col-md-10">
                    <x-forms.search-select name="form.compliance_officer_id" label="Oficial de cumplimiento" search="userSearch"
                                           select="selectUser" :results="$this->userResults" placeholder="Buscar usuario por nombre o identificación" />
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    @if ($form->compliance_officer_id)
                        <button type="button" wire:click="clearComplianceOfficer" class="btn btn-light w-100">Quitar</button>
                    @endif
                </div>
                <div class="col-md-10">
                    <x-forms.search-select name="form.compliance_alternate_officer_id" id="company-compliance-alternate" label="Oficial de cumplimiento suplente"
                                           search="alternateUserSearch" select="selectAlternateUser" :results="$this->alternateUserResults"
                                           placeholder="Buscar usuario por nombre o identificación" />
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    @if ($form->compliance_alternate_officer_id)
                        <button type="button" wire:click="clearAlternateComplianceOfficer" class="btn btn-light w-100">Quitar</button>
                    @endif
                </div>
            </x-forms.section>

            <x-forms.section title="Revisión del FO-300-01" icon="bi-pen"
                             description="El director del proceso siempre aprueba. Sin cargos marcados, verifica cualquiera con el permiso de procesar.">
                <div class="col-12">
                    <x-forms.select name="form.provider_pep_management_approval" id="company-management-approval" label="Aprobación de Gerencia (PEP)" required
                                    :options="\App\Enums\ManagementApprovalMode::options()"
                                    hint="En físico, la firma de Gerencia se registra como información y no bloquea la aprobación del director." />
                </div>
                @foreach (['administrative' => 'Cargos que verifican proveedores administrativos', 'commercial' => 'Cargos que verifican proveedores comerciales'] as $key => $title)
                    <div class="col-md-6" wire:key="verifiers-{{ $key }}">
                        <label class="form-label">{{ $title }}</label>
                        <div id="company-verifiers-{{ $key }}" class="border rounded p-2 overflow-auto" style="max-height: 14rem;">
                            @foreach ($this->positions as $positionId => $positionName)
                                <div class="form-check" wire:key="verifier-{{ $key }}-{{ $positionId }}">
                                    <input id="verifier-{{ $key }}-{{ $positionId }}" type="checkbox" class="form-check-input"
                                           value="{{ $positionId }}" wire:model="form.{{ $key }}_verifier_positions">
                                    <label for="verifier-{{ $key }}-{{ $positionId }}" class="form-check-label">{{ $positionName }}</label>
                                </div>
                            @endforeach
                        </div>
                        @error("form.{$key}_verifier_positions.*")<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="col-12">
                    <x-forms.checkbox name="form.provider_invitation_without_approved_form" id="company-invitation-without-form"
                                      label="Enviar el enlace del FO-300-01 también a proveedores sin un formato aprobado"
                                      hint="Encendido, el proveedor diligencia y firma su primer formato (vinculación) desde el enlace. Apagado, el enlace solo sirve para actualizar un formato ya aprobado." />
                </div>
            </x-forms.section>

            <x-forms.section title="Revisión del formato de clientes" icon="bi-person-check"
                             description="FO-300-14 / FO-300-36. Aprueba la Dirección Comercial; los PEP la Gerencia y los asociados el Consejo de Administración por acta (firma la Gerencia).">
                <div class="col-md-6">
                    <x-forms.select name="form.customer_pep_management_approval" id="company-customer-management-approval" label="Aprobación de Gerencia (PEP y asociados)" required
                                    :options="\App\Enums\ManagementApprovalMode::options()"
                                    hint="En físico, quien procesa clientes registra la firma en papel (y el acta en los asociados) y con eso el formato queda aprobado." />
                </div>
                <div class="col-md-6" wire:key="verifiers-customer">
                    <label class="form-label">Cargos que verifican clientes</label>
                    <div id="company-verifiers-customer" class="border rounded p-2 overflow-auto" style="max-height: 14rem;">
                        @foreach ($this->positions as $positionId => $positionName)
                            <div class="form-check" wire:key="verifier-customer-{{ $positionId }}">
                                <input id="verifier-customer-{{ $positionId }}" type="checkbox" class="form-check-input"
                                       value="{{ $positionId }}" wire:model="form.customer_verifier_positions">
                                <label for="verifier-customer-{{ $positionId }}" class="form-check-label">{{ $positionName }}</label>
                            </div>
                        @endforeach
                    </div>
                    @error('form.customer_verifier_positions.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6" wire:key="sellers-customer">
                    <label class="form-label">Cargos de los vendedores</label>
                    <div id="company-sellers-customer" class="border rounded p-2 overflow-auto" style="max-height: 14rem;">
                        @foreach ($this->positions as $positionId => $positionName)
                            <div class="form-check" wire:key="seller-customer-{{ $positionId }}">
                                <input id="seller-customer-{{ $positionId }}" type="checkbox" class="form-check-input"
                                       value="{{ $positionId }}" wire:model="form.customer_seller_positions">
                                <label for="seller-customer-{{ $positionId }}" class="form-check-label">{{ $positionName }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text">Solo los usuarios activos con estos cargos aparecen como vendedor de un cliente. Sin cargos marcados, aparecen todos.</div>
                    @error('form.customer_seller_positions.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <x-forms.checkbox name="form.customer_invitation_without_approved_form" id="company-customer-invitation-without-form"
                                      label="Enviar el enlace del formato también a clientes sin un formato aprobado"
                                      hint="Encendido, el cliente diligencia y firma su primer formato desde el enlace (por ejemplo, los de la carga inicial sin formato digital). Apagado, el enlace solo sirve para actualizar un formato ya aprobado." />
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save,logo" />
        </x-slot:footer>
    </x-modal>
</div>

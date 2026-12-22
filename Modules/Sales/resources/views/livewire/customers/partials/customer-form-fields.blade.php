{{--
    Campos del formato de clientes FO-300-14 (natural) y FO-300-36 (jurídica), secciones 1 a 5, más el espacio
    reservado de la empresa. Variables: $form (CustomerForm) y $portal (bool: true en la página del cliente, fase 3,
    oculta el espacio reservado). El componente usa el trait ProvidesCustomerFormOptions.
--}}
@use('App\Enums\IdentityDocumentType')
@use('App\Enums\PersonType')
@use('App\Enums\ResidenceZone')
@use('Modules\Sales\App\Enums\CustomerChannel')
@use('Modules\Sales\App\Enums\CustomerContactRole')
@use('Modules\Sales\App\Enums\CustomerLinkedBy')
@use('Modules\Sales\App\Livewire\Forms\CustomerForm')
@use('Modules\Sales\App\Support\CustomerDeclarations')

@php
    $portal ??= false;
    $natural = $form->isNatural();
    $options = $this->formOptions;
    $locked = $form->identityLocked;
@endphp

{{-- 1. Información del cliente --}}
<x-forms.section title="Información del cliente" icon="bi-person-vcard"
                 :description="$locked ? 'La identificación de un cliente aprobado no se modifica.' : null">
    <div class="col-md-3">
        <x-forms.select name="form.person_type" id="customer-person-type" label="Tipo de persona" required
                        :options="PersonType::options()" model-modifier="live" :disabled="$locked" />
    </div>
    <div class="col-md-3">
        <x-forms.select name="form.document_type" id="customer-document-type" :label="$natural ? 'Tipo de identificación' : 'Tipo de documento'" required
                        :options="IdentityDocumentType::optionsFor($form->personType()->documentTypes())"
                        model-modifier="live" :disabled="$locked" />
    </div>
    <div class="col-md-3">
        <x-forms.input name="form.identification" id="customer-identification" :label="$natural ? 'Número de identificación' : 'NIT'" required
                       hint="Sin puntos ni dígito de verificación." :disabled="$locked" autocomplete="off" />
    </div>
    <div class="col-md-3">
        @if ($natural)
            <x-forms.input name="form.document_issued_on" id="customer-document-issued-on" label="Fecha de expedición" type="date" required />
        @else
            <x-forms.searchable-select name="form.country_id" id="customer-country" label="País de constitución" required
                                       :options="$this->countries" placeholder="Seleccione" />
        @endif
    </div>
    <div class="col-md-6">
        <x-forms.input name="form.name" id="customer-name" :label="$natural ? 'Nombres y apellidos' : 'Razón social'" required
                       :autocomplete="$natural ? 'name' : 'organization'" />
    </div>
    @if ($natural)
        <div class="col-md-3">
            <x-forms.searchable-select name="form.country_id" id="customer-country" label="País de residencia" required
                                       :options="$this->countries" placeholder="Seleccione" />
        </div>
        @if ($form->requiresNationality())
            <div class="col-md-3">
                <x-forms.searchable-select name="form.nationality_country_id" id="customer-nationality" label="Nacionalidad" required
                                           :options="$this->countries" placeholder="Seleccione" />
            </div>
        @endif
    @else
        <div class="col-md-3">
            <x-forms.select name="form.tax_regime" id="customer-tax-regime" label="Régimen tributario" required
                            :options="$options['tax_regime']" placeholder="Seleccione" />
        </div>
        <div class="col-md-3">
            <x-forms.select name="form.company_type" id="customer-company-type" label="Tipo de empresa" required
                            :options="$options['company_type']" placeholder="Seleccione"
                            hint="Las entidades públicas anexan el acuerdo de creación." />
        </div>
    @endif
</x-forms.section>

{{-- Domicilio y contacto --}}
<x-forms.section title="Domicilio y contacto" icon="bi-geo-alt">
    <div class="col-md-4">
        <x-forms.searchable-select name="form.department_id" id="customer-department" label="Departamento de domicilio" required
                                   :options="$this->departments" placeholder="Seleccione" model-modifier="live" />
    </div>
    <div class="col-md-4">
        <x-forms.searchable-select name="form.municipality_id" id="customer-municipality" label="Municipio de domicilio" required
                                   :options="$this->municipalities" placeholder="Seleccione" />
    </div>
    @if ($natural)
        <div class="col-md-4">
            <x-forms.select name="form.residence_zone" id="customer-zone" label="Zona" required :options="ResidenceZone::options()" placeholder="Seleccione" />
        </div>
    @endif
    <div class="col-md-{{ $natural ? '12' : '4' }}">
        <x-forms.input name="form.address" id="customer-address" label="Dirección de domicilio" required autocomplete="street-address" />
    </div>
    <div class="col-md-6">
        <x-forms.input name="form.phone" id="customer-phone" label="Teléfono / celular" required autocomplete="tel" />
    </div>
    <div class="col-md-6">
        <x-forms.input name="form.email" id="customer-email" label="Correo electrónico" type="email" required autocomplete="email" />
    </div>
</x-forms.section>

{{-- Perfil de la persona natural o representante legal --}}
@if ($natural)
    <x-forms.section title="Perfil de la persona natural" icon="bi-person">
        <div class="col-md-4">
            <x-forms.input name="form.birth_date" id="customer-birth-date" label="Fecha de nacimiento" type="date" required />
        </div>
        <div class="col-md-4">
            <x-forms.searchable-select name="form.birth_department_id" id="customer-birth-department" label="Departamento de nacimiento"
                                       :options="$this->departments" placeholder="Seleccione" model-modifier="live" />
        </div>
        <div class="col-md-4">
            <x-forms.searchable-select name="form.birth_municipality_id" id="customer-birth-municipality" label="Municipio de nacimiento"
                                       :options="$this->birthMunicipalities" placeholder="Seleccione" />
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.education_level" id="customer-education" label="Nivel de educación" required
                            :options="$options['education_level']" placeholder="Seleccione" />
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.occupation" id="customer-occupation" label="Ocupación" required
                            :options="$options['occupation']" placeholder="Seleccione" model-modifier="live" />
        </div>
        @if ($form->occupation === CustomerForm::OTHER_OPTION)
            <div class="col-md-4">
                <x-forms.input name="form.occupation_other" id="customer-occupation-other" label="¿Cuál ocupación?" required />
            </div>
        @endif
        @if ($form->occupation === CustomerForm::INDEPENDENT_OPTION)
            <div class="col-md-4">
                <x-forms.input name="form.independent_activity" id="customer-independent-activity" label="Actividad económica (independientes)" required />
            </div>
        @endif
        <div class="col-md-6">
            <x-forms.searchable-select name="form.protection_groups" id="customer-protection-groups" label="Grupo de protección especial constitucional" required multiple
                                       :options="$options['protection_group']" placeholder="Seleccione uno o varios" model-modifier="live"
                                       hint="Elija todos los que apliquen, o «No aplica»." />
        </div>
        @if (in_array(CustomerForm::OTHER_OPTION, $form->protection_groups, true))
            <div class="col-md-6">
                <x-forms.input name="form.protection_group_other" id="customer-protection-other" label="¿Cuál grupo?" required />
            </div>
        @endif
        <div class="col-md-6">
            <x-forms.input name="form.employer_name" id="customer-employer" label="Empresa donde labora" hint="Si aplica." />
        </div>
        @if ($form->isMinor())
            <div class="col-md-8">
                <x-forms.input name="form.minor_representative_name" id="customer-minor-rep" label="Representante legal o apoderado del menor" required />
            </div>
            <div class="col-md-4">
                <x-forms.input name="form.minor_representative_identification" id="customer-minor-rep-id" label="Identificación del representante" required />
            </div>
        @endif
    </x-forms.section>
@else
    <x-forms.section title="Representante legal" icon="bi-person-badge">
        <div class="col-md-6">
            <x-forms.input name="form.legal_representative_name" id="customer-legal-rep" label="Nombre completo" required />
        </div>
        <div class="col-md-3">
            <x-forms.select name="form.legal_representative_document_type" id="customer-legal-rep-type" label="Tipo de identificación" required
                            :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forLegalRepresentative())" placeholder="Seleccione" />
        </div>
        <div class="col-md-3">
            <x-forms.input name="form.legal_representative_identification" id="customer-legal-rep-id" label="Número de identificación" required />
        </div>
    </x-forms.section>
@endif

{{-- Actividad económica (CIIU) --}}
<x-forms.section title="Actividad económica" icon="bi-briefcase" :description="$natural ? 'El CIIU es opcional en persona natural (si aplica).' : null">
    <div class="col-md-6">
        <x-forms.search-select name="form.economic_activity_id" label="CIIU" :required="! $natural" search="activitySearch"
                               select="selectActivity" :results="$this->activityResults" placeholder="Código o actividad (ej. 4773)" />
    </div>
    <div class="col-md-6">
        <x-forms.input name="form.economic_activity_description" id="customer-activity-description" label="Actividad económica" readonly
                       hint="Se toma del CIIU elegido." />
    </div>
</x-forms.section>

{{-- 2. Información financiera --}}
<x-forms.section :title="$natural ? 'Declaración de ingresos ($)' : 'Información financiera ($)'" icon="bi-cash-coin"
                 description="Dato sensible: solo lo ven quienes verifican y aprueban.">
    <div class="col-md-4">
        <x-forms.money name="form.monthly_income" id="customer-monthly-income" label="Ingresos mensuales (actividad principal)" required />
    </div>
    <div class="col-md-4">
        <x-forms.money name="form.other_income" id="customer-other-income" :label="$natural ? 'Valor de otros ingresos' : 'Otros ingresos no operacionales o de otra actividad'" />
    </div>
    @if ($natural)
        <div class="col-md-4">
            <x-forms.input name="form.other_income_activity" id="customer-other-income-activity" label="¿De qué actividad?" />
        </div>
    @else
        <div class="col-md-4">
            <x-forms.money name="form.total_assets" id="customer-assets" label="Total de activos" required />
        </div>
        <div class="col-md-4">
            <x-forms.money name="form.total_liabilities" id="customer-liabilities" label="Total de pasivos" required />
        </div>
        <div class="col-md-4">
            <x-forms.money name="form.total_equity" id="customer-equity" label="Total de patrimonio" required allow-negative />
        </div>
    @endif
    <div class="col-12">
        <x-forms.checkbox name="form.in_insolvency" id="customer-insolvency" label="Se encuentra actualmente en un proceso de ley de insolvencia" />
    </div>
    <div class="col-md-6">
        <x-forms.checkbox name="form.foreign_currency_operations" id="customer-foreign-ops" label="Realiza operaciones en moneda extranjera" model-modifier="live" />
        <x-forms.checkbox name="form.has_foreign_accounts" id="customer-foreign-accounts" label="Posee cuentas en moneda extranjera" class="mt-2" model-modifier="live" />
    </div>
    @if ($form->foreign_currency_operations)
        <div class="col-md-6">
            <x-forms.input name="form.foreign_currency_detail" id="customer-foreign-detail" label="¿Cuáles?" required />
        </div>
    @endif
    @if ($form->has_foreign_accounts)
        <div class="col-md-4">
            <x-forms.searchable-select name="form.foreign_account_country_id" id="customer-foreign-account-country" label="País de la cuenta" required
                                       :options="$this->countries" placeholder="Seleccione" />
        </div>
        <div class="col-md-4">
            <x-forms.input name="form.foreign_account_bank" id="customer-foreign-account-bank" label="Entidad financiera" required />
        </div>
        <div class="col-md-4">
            <x-forms.input name="form.foreign_account_type" id="customer-foreign-account-type" label="Tipo de cuenta" required hint="Ej. ahorros, corriente." />
        </div>
    @endif
</x-forms.section>

{{-- 3. PEP --}}
<x-forms.section title="Personas expuestas políticamente (PEP)" icon="bi-bank"
                 description="Cualquier respuesta afirmativa califica al cliente como PEP (riesgo alto). Todo asociado es PEP.">
    <div class="col-md-4">
        <x-forms.checkbox name="form.manages_public_resources" id="customer-public-resources" label="Administra recursos públicos" model-modifier="live" />
    </div>
    <div class="col-md-4">
        <x-forms.checkbox name="form.declares_pep" id="customer-declares-pep" label="Es una persona expuesta políticamente" model-modifier="live" />
    </div>
    <div class="col-md-4">
        <x-forms.checkbox name="form.has_pep_relationship" id="customer-pep-relationship" label="Tiene relación con un PEP" model-modifier="live"
                          hint="Padres, cónyuge, suegros, hijos, yerno/nuera, abuelos, hermanos, cuñados o nietos de un PEP, o relación de asociación." />
    </div>
    @if ($form->requiresPublicOffice())
        <div class="col-md-6">
            <x-forms.input name="form.public_office" id="customer-public-office" label="Cargo público" required />
        </div>
        <div class="col-md-3">
            <x-forms.input name="form.pep_starts_on" id="customer-pep-starts" label="Inicio en el cargo PEP" type="date" required />
        </div>
        <div class="col-md-3">
            <x-forms.input name="form.pep_ends_on" id="customer-pep-ends" label="Fin del cargo PEP" type="date" hint="Vacío si sigue vigente." />
        </div>
    @endif
    @if ($form->has_pep_relationship)
        <div class="col-12">
            <div class="alert alert-info py-2 mb-0 small">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                {{ $portal ? 'Agregue más abajo' : 'Después de guardar, agregue' }} a la persona PEP con quien tiene relación en <strong>Grupo básico familiar PEP</strong>{{ $portal ? '' : ' del detalle' }},
                marcando <strong>Es PEP</strong> con su cargo.
            </div>
        </div>
    @endif
</x-forms.section>

{{-- 4. Pedidos y facturación electrónica --}}
<x-forms.section title="Pedidos y facturación electrónica" icon="bi-telephone"
                 description="En Facturación electrónica van los datos de quien recibe la factura. Deje vacía la fila que no aplica; si la diligencia, el cargo es obligatorio.">
    @foreach (CustomerContactRole::cases() as $role)
        <div class="col-md-2 d-flex align-items-end"><span class="form-label fw-semibold mb-2">{{ $role->label() }}</span></div>
        <div class="col-md-3">
            <x-forms.input name="form.contacts.{{ $role->value }}.name" id="customer-contact-{{ $role->value }}-name" label="Nombre de la persona" />
        </div>
        <div class="col-md-3">
            <x-forms.input name="form.contacts.{{ $role->value }}.job_title" id="customer-contact-{{ $role->value }}-job-title" label="Cargo" />
        </div>
        <div class="col-md-2">
            <x-forms.input name="form.contacts.{{ $role->value }}.email" id="customer-contact-{{ $role->value }}-email" label="Correo" type="email" />
        </div>
        <div class="col-md-2">
            <x-forms.input name="form.contacts.{{ $role->value }}.phone" id="customer-contact-{{ $role->value }}-phone" label="Teléfono" />
        </div>
    @endforeach
    <div class="col-12">
        <x-forms.textarea name="form.orders_reception_schedule" id="customer-reception-schedule" label="Recepción de pedidos" rows="2"
                          hint="Días y horarios, si hay restricciones en la recepción." />
    </div>
</x-forms.section>

{{-- 5. Declaraciones --}}
<x-forms.section title="Declaraciones y autorizaciones" icon="bi-patch-check"
                 description="Las cuatro primeras son obligatorias para enviar el formato; el RTVSS y las centrales de riesgo son autorizaciones. Pase el mouse por el ícono para leer el texto completo.">
    @foreach (CustomerDeclarations::for($form->personType()) as $field => $declaration)
        <div class="col-md-6" wire:key="customer-declaration-{{ $field }}">
            <x-forms.checkbox name="form.{{ $field }}" id="customer-{{ str_replace('_', '-', $field) }}" :label="$declaration['label']" :info="$declaration['text']" />
        </div>
    @endforeach
</x-forms.section>

{{-- Espacio reservado para uso exclusivo de la empresa (no se muestra en la página del cliente). --}}
@unless ($portal)
    <x-forms.section title="Espacio reservado de la empresa" icon="bi-building-lock" id="customer-internal-section"
                     description="Lo diligencia el funcionario que vincula. El nivel de riesgo se calcula solo: PEP alto, natural medio, jurídica bajo.">
        <div class="col-md-4 d-flex align-items-end">
            <x-forms.checkbox name="form.is_associate" id="customer-is-associate" label="Es asociado de la cooperativa"
                              info="Los asociados son PEP: los verifica el oficial de cumplimiento y los aprueba el Consejo de Administración por acta." />
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.linked_by" id="customer-linked-by" label="Cliente vinculado por" required
                            :options="CustomerLinkedBy::options()" model-modifier="live" />
        </div>
        <div class="col-md-4">
            @if ($form->requiresSeller())
                <x-forms.searchable-select name="form.seller_id" id="customer-seller" label="Vendedor" required :options="$options['seller']"
                                           placeholder="Seleccione" hint="Recibe el aviso cuando el cliente firma por el enlace." />
            @else
                <x-forms.input name="form.linker_name" id="customer-linker-name" label="Funcionario que vincula" />
            @endif
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.price_list" id="customer-price-list" label="Listado de precio" required
                            :options="$options['price_list']" placeholder="Seleccione" />
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.channel" id="customer-channel" label="Canal" required
                            :options="CustomerChannel::options()" placeholder="Seleccione" />
        </div>
        <div class="col-md-4">
            <x-forms.select name="form.commercial_segment" id="customer-commercial-segment" label="Segmento comercial" required
                            :options="$options['commercial_segment']" placeholder="Seleccione" />
        </div>
    </x-forms.section>
@endunless

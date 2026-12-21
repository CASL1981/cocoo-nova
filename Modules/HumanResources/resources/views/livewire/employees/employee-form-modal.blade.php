@use('App\Enums\IdentityDocumentType')
@use('Modules\HumanResources\App\Enums\BloodType')
@use('Modules\HumanResources\App\Enums\Gender')
@use('Modules\HumanResources\App\Enums\MilitaryCardClass')

{{-- Traspaso del usuario de un correo institucional (empleado retirado → reemplazo): se confirma con SweetAlert. --}}
<div x-data
     x-on:employee-transfer-confirm.window="confirmAction({ title: 'Traspasar usuario', text: $event.detail.message, icon: 'question', confirmButtonText: 'Sí, traspasar' }).then(() => $wire.confirmTransfer()).catch(() => {})">
    <x-modal wire-model="show" :title="$form->employee ? 'Editar empleado' : 'Agregar empleado'"
             subtitle="Talento Humano · Datos del empleado" icon="bi-person-vcard" size="xl">
        <div class="modal-body">
            <x-forms.section title="Identificación" icon="bi-person-badge">
                <div class="col-md-3">
                    <x-forms.select name="form.document_type" id="employee-document-type" label="Tipo de documento" required
                                    :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forPeople())" model-modifier="live" />
                </div>
                <div class="col-md-3">
                    <x-forms.input name="form.identification" id="employee-identification" label="Identificación" required maxlength="15" autocomplete="off" />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.expedition_department_id" id="employee-expedition-department" label="Departamento de expedición"
                                               :options="$this->departmentOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.expedition_municipality_id" id="employee-expedition-city" label="Ciudad de expedición"
                                               :options="$this->cityOptions('expedition')" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.first_name" id="employee-first-name" label="Nombres" required maxlength="100" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.last_name" id="employee-last-name" label="Apellidos" required maxlength="100" />
                </div>
            </x-forms.section>

            <x-forms.section title="Residencia y contacto" icon="bi-house">
                <div class="col-md-6">
                    <x-forms.input name="form.email" id="employee-email" type="email" label="Correo personal" required maxlength="150" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.institutional_email" id="employee-institutional-email" type="email" label="Correo institucional" maxlength="150"
                                   hint="Opcional. Si lo tiene, es su correo de ingreso al sistema; si no, ingresa con el personal." />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.mobile_phone" id="employee-mobile" label="Celular" required maxlength="20" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.emergency_phone" id="employee-emergency" label="Teléfono de emergencia" required maxlength="20"
                                   hint="De un familiar o persona de contacto." />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.residence_department_id" id="employee-residence-department" label="Departamento" required
                                               :options="$this->departmentOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.residence_municipality_id" id="employee-residence-city" label="Ciudad" required
                                               :options="$this->cityOptions('residence')" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.address" id="employee-address" label="Dirección" required maxlength="250" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.neighborhood" id="employee-neighborhood" label="Barrio" maxlength="100" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.housing_type" id="employee-housing" label="Tipo de vivienda" required
                                    :options="$this->housingOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.stratum" id="employee-stratum" label="Estrato" required
                                    :options="array_combine(range(1, 6), range(1, 6))" placeholder="Seleccione" />
                </div>
            </x-forms.section>

            <x-forms.section title="Datos personales" icon="bi-person">
                <div class="col-md-3">
                    <x-forms.select name="form.gender" id="employee-gender" label="Sexo" required :options="Gender::options()" placeholder="Seleccione" />
                </div>
                <div class="col-md-3">
                    <x-forms.input name="form.birth_date" id="employee-birth-date" type="date" label="Fecha de nacimiento" required />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.birth_department_id" id="employee-birth-department" label="Departamento de nacimiento"
                                               :options="$this->departmentOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-3">
                    <x-forms.searchable-select name="form.birth_municipality_id" id="employee-birth-city" label="Ciudad de nacimiento"
                                               :options="$this->cityOptions('birth')" placeholder="Seleccione" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.blood_type" id="employee-blood-type" label="Grupo sanguíneo y RH" required
                                    :options="BloodType::options()" placeholder="Seleccione" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.marital_status" id="employee-marital-status" label="Estado civil" required
                                    :options="$this->maritalOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.children_count" id="employee-children" type="number" min="0" max="20" label="Número de hijos" required />
                </div>
            </x-forms.section>

            <x-forms.section title="Servicio militar" icon="bi-shield" description="Opcional.">
                <div class="col-md-4">
                    <x-forms.input name="form.military_card_number" id="employee-military-number" label="Número de libreta" maxlength="30" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.military_card_class" id="employee-military-class" label="Clase"
                                    :options="MilitaryCardClass::options()" placeholder="Sin libreta" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.military_district" id="employee-military-district" label="Distrito militar" maxlength="50" />
                </div>
            </x-forms.section>

            <x-forms.section title="Datos laborales" icon="bi-briefcase">
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.position_id" id="employee-position" label="Cargo" required
                                               :options="$this->positionOptions" placeholder="Seleccione"
                                               hint="Talento Humano → Cargos. El proceso del cargo es el área del empleado." />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.service_point_id" id="employee-service-point" label="Sede" required
                                               :options="$this->servicePointOptions" placeholder="Seleccione" hint="Centro de operación donde trabaja." />
                </div>
            </x-forms.section>

            <x-forms.section title="Foto" icon="bi-camera" description="Opcional. Sale en la novedad de ingreso.">
                <div class="col-md-8">
                    <x-forms.field id="employee-photo" name="photo" label="Foto del empleado" hint="PNG, JPG o WEBP, máximo 2 MB. Preferiblemente tipo documento (vertical).">
                        <input id="employee-photo" type="file" wire:model="photo" accept="image/png,image/jpeg,image/webp"
                               @class(['form-control', 'is-invalid' => $errors->has('photo')])>
                    </x-forms.field>
                    @if ($this->currentPhoto && ! $photo)
                        <div class="form-check mt-2">
                            <input id="employee-remove-photo" type="checkbox" wire:model="removePhoto" class="form-check-input">
                            <label for="employee-remove-photo" class="form-check-label">Quitar la foto actual</label>
                        </div>
                    @endif
                </div>
                <div class="col-md-4 text-center">
                    @if ($photo && $photo->isPreviewable())
                        <img src="{{ $photo->temporaryUrl() }}" alt="Vista previa de la foto" class="employee-photo">
                    @elseif ($this->currentPhoto)
                        <img src="{{ $this->currentPhoto }}" alt="Foto del empleado" class="employee-photo">
                    @else
                        <div class="employee-photo employee-photo-empty"><i class="bi bi-person-bounding-box" aria-hidden="true"></i></div>
                    @endif
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save,photo" />
        </x-slot:footer>
    </x-modal>
</div>

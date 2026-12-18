@use('Modules\HumanResources\App\Enums\CompanyNature')

<div>
    <x-modal wire-model="show" :title="$lineId ? 'Editar experiencia laboral' : 'Agregar experiencia laboral'"
             :subtitle="'Experiencia laboral · '.$this->employee->fullName()" icon="bi-briefcase" size="lg">
        <div class="modal-body">
            @error('employee')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <x-forms.section title="Empresa y cargo" icon="bi-building">
                <div class="col-md-8">
                    <x-forms.input name="form.company" id="experience-company" label="Empresa" required maxlength="200" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.nature" id="experience-nature" label="Naturaleza" required :options="CompanyNature::options()" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.position" id="experience-position" label="Cargo" required maxlength="150" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.immediate_supervisor" id="experience-supervisor" label="Jefe inmediato" maxlength="150" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.start_date" id="experience-start" type="date" label="Fecha de inicio" required />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.end_date" id="experience-end" type="date" label="Fecha de retiro" hint="Vacío si es su trabajo actual." />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.contract_type" id="experience-contract" label="Tipo de contrato" placeholder="Seleccione"
                                    :options="$this->contractTypeOptions" />
                </div>
                <div class="col-md-4">
                    <x-forms.searchable-select name="form.department_id" id="experience-department" label="Departamento"
                                               :options="$this->departmentOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-4">
                    <x-forms.searchable-select name="form.municipality_id" id="experience-city" label="Ciudad"
                                               :options="$this->cityOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.phone" id="experience-phone" label="Teléfono" maxlength="20" />
                </div>
                @if ($this->canViewSensitive)
                    <div class="col-md-4">
                        <x-forms.money name="form.salary" id="experience-salary" label="Último salario" hint="Dato sensible." />
                    </div>
                @endif
            </x-forms.section>

            <x-forms.section title="Funciones y retiro" icon="bi-card-text">
                <div class="col-12">
                    <x-forms.textarea name="form.main_duties" id="experience-duties" label="Funciones principales" rows="3" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="form.reason_for_leaving" id="experience-reason" label="Motivo de retiro" rows="2" />
                </div>
            </x-forms.section>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

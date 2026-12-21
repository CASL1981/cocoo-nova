@use('Modules\HumanResources\App\Enums\ContractType')

<div>
    <x-modal wire-model="show" :title="$contractId ? 'Editar contrato' : 'Nuevo contrato'"
             subtitle="Contrato de trabajo · el tipo define la plantilla del PDF" icon="bi-file-earmark-text" size="lg">
        <div class="modal-body">
            @error('form.contract')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

            <x-forms.section title="Empleado y tipo" icon="bi-person-vcard">
                <div class="col-md-7">
                    @if ($employeeFixed)
                        <x-forms.select name="form.employee_id" id="contract-employee" label="Empleado" required :options="$this->employeeOptions" disabled />
                    @else
                        <x-forms.searchable-select name="form.employee_id" id="contract-employee" label="Empleado" required
                                                   :options="$this->employeeOptions" placeholder="Buscar empleado" model-modifier="live"
                                                   hint="Empleados activos sin contrato activo." />
                    @endif
                </div>
                <div class="col-md-5">
                    <x-forms.select name="form.contract_type" id="contract-type" label="Tipo de contrato" required
                                    :options="ContractType::options()" model-modifier="live" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.hiring_date" id="contract-hiring-date" type="date" label="Fecha de ingreso" required />
                </div>
                @if ($form->contract_type === ContractType::FixedTerm->value)
                    <div class="col-md-4">
                        <x-forms.input name="form.end_date" id="contract-end-date" type="date" label="Fecha de terminación" required
                                       hint="Antes de cumplir un año." />
                    </div>
                @endif
                <div class="col-md-4">
                    <x-forms.input name="form.probation_days" id="contract-probation" type="number" min="1" max="60" label="Período de prueba (días)"
                                   :required="$form->contract_type === ContractType::FixedTerm->value" hint="Máximo 60 días." />
                </div>
                @if ($form->contract_type === ContractType::WorkLabor->value)
                    <div class="col-12">
                        <x-forms.input name="form.job" id="contract-job" label="Labor contratada" required maxlength="200"
                                       hint="Con su verbo, como sigue a «durante el tiempo que…»: ej. duren las vacaciones del funcionario Juan Pérez." />
                    </div>
                @endif
            </x-forms.section>

            <x-forms.section title="Cargo y lugar de trabajo" icon="bi-geo-alt">
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.position_id" id="contract-position" label="Cargo" required
                                               :options="$this->positionOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.service_point_id" id="contract-service-point" label="Sede" required
                                               :options="$this->servicePointOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.department_id" id="contract-department" label="Departamento" required
                                               :options="$this->departmentOptions" placeholder="Seleccione" model-modifier="live" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.work_municipality_id" id="contract-city" label="Ciudad donde trabaja" required
                                               :options="$this->cityOptions" placeholder="Seleccione" />
                </div>
            </x-forms.section>

            @if ($form->contract_type === ContractType::FixedTerm->value)
                <x-forms.section title="Labores para las cuales ha sido contratado" icon="bi-list-check">
                    <div class="col-12">
                        <x-forms.textarea name="form.functions" id="contract-functions" label="Funciones" rows="5" maxlength="5000"
                                          hint="Se proponen desde las funciones del cargo (Talento Humano → Cargos); ajústalas si este contrato es distinto." />
                    </div>
                </x-forms.section>
            @endif

            <x-forms.section title="Condiciones" icon="bi-cash-coin">
                @if ($form->withSalary)
                    <div class="col-md-6">
                        <x-forms.money name="form.salary" id="contract-salary" label="Salario mensual" required hint="Dato sensible." />
                    </div>
                @endif
                <div class="col-md-6">
                    <x-forms.select name="form.work_schedule" id="contract-schedule" label="Jornada" placeholder="Seleccione"
                                    :options="$this->workScheduleOptions" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="form.observations" id="contract-observations" label="Observaciones" rows="2" maxlength="500" />
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

@use('Modules\HumanResources\App\Enums\ArlRiskLevel')
@use('Modules\HumanResources\App\Enums\ContractType')

<div>
    <x-modal wire-model="show" :title="$noveltyId ? 'Editar novedad' : 'Agregar novedad'"
             :subtitle="'Seguridad social y novedades · '.$this->contract->full_name" icon="bi-shield-plus" size="lg">
        <div class="modal-body">
            @error('form.contract')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

            <x-forms.section title="Vigencia" icon="bi-calendar-range">
                <div class="col-md-6">
                    <x-forms.input name="form.starts_on" id="novelty-starts-on" type="date" label="Inicio" required
                                   hint="Desde el ingreso del contrato ({{ $this->contract->hiring_date->format('d/m/Y') }})." />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.ends_on" id="novelty-ends-on" type="date" label="Fin"
                                   hint="Vacío = vigente. Para registrar otra novedad, pon aquí el fin de esta." />
                </div>
            </x-forms.section>

            <x-forms.section title="Condiciones" icon="bi-briefcase">
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.position_id" id="novelty-position" label="Cargo" required
                                               :options="$this->positionOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.service_point_id" id="novelty-service-point" label="Sede (centro de operación)" required
                                               :options="$this->servicePointOptions" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="form.contract_type" id="novelty-contract-type" label="Tipo de contrato" required
                                    placeholder="Seleccione" :options="ContractType::options()" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="form.work_schedule" id="novelty-schedule" label="Jornada" placeholder="Seleccione"
                                    :options="$form->optionsFor('work_schedule')" />
                </div>
                @if ($form->withSalary)
                    <div class="col-md-6">
                        <x-forms.money name="form.salary" id="novelty-salary" label="Salario mensual" required hint="Dato sensible." />
                    </div>
                @endif
            </x-forms.section>

            <x-forms.section title="Seguridad social" icon="bi-shield-plus"
                             description="Las entidades se administran en Talento Humano → Características.">
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.eps" id="novelty-eps" label="EPS" required
                                               :options="$form->optionsFor('eps')" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.pension_fund" id="novelty-pension" label="Fondo de pensiones" required
                                               :options="$form->optionsFor('pension_fund')" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.severance_fund" id="novelty-severance" label="Fondo de cesantías"
                                               :options="$form->optionsFor('severance_fund')" placeholder="Sin fondo de cesantías" />
                </div>
                <div class="col-md-6">
                    <x-forms.searchable-select name="form.arl" id="novelty-arl" label="ARL" required
                                               :options="$form->optionsFor('arl')" placeholder="Seleccione" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="form.arl_risk_level" id="novelty-risk" label="Clase de riesgo (ARL)" required
                                    placeholder="Seleccione" :options="ArlRiskLevel::options()" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="form.observations" id="novelty-observations" label="Observaciones" rows="2" maxlength="500" />
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

@use('Modules\HumanResources\App\Models\AcademicRecord')
@use('Modules\HumanResources\App\Models\HrCharacteristicOption')

<div>
    <x-modal wire-model="show" :title="$lineId ? 'Editar registro académico' : 'Agregar registro académico'"
             :subtitle="'Información académica · '.$this->employee->fullName()" icon="bi-mortarboard" size="lg">
        <div class="modal-body">
            @error('employee')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.select name="form.education_level" id="academic-level" label="Nivel educativo" required placeholder="Seleccione"
                                    :options="HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE, $form->savedLevel)" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="form.academic_modality" id="academic-modality" label="Modalidad" placeholder="Seleccione"
                                    :options="HrCharacteristicOption::namesFor(AcademicRecord::MODALITY_CODE, $form->savedModality)" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.institution" id="academic-institution" label="Institución" required maxlength="200" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.degree" id="academic-degree" label="Título o programa" maxlength="200" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.duration" id="academic-duration" label="Duración" maxlength="50" hint="Ej. 5 años, 120 horas." />
                </div>
                <div class="col-md-4 d-flex align-items-center">
                    <x-forms.checkbox name="form.graduated" id="academic-graduated" label="Se graduó" model-modifier="live" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.completion_date" id="academic-completion" type="date"
                                   :label="$form->graduated ? 'Fecha de grado' : 'Fecha de terminación'" :required="$form->graduated" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.professional_card" id="academic-card" label="Tarjeta profesional" maxlength="50" />
                </div>
            </div>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

@use('App\Enums\IdentityDocumentType')
@use('Modules\HumanResources\App\Models\AcademicRecord')
@use('Modules\HumanResources\App\Models\FamilyMember')
@use('Modules\HumanResources\App\Models\HrCharacteristicOption')

<div>
    <x-modal wire-model="show" :title="$lineId ? 'Editar familiar' : 'Agregar familiar'"
             :subtitle="'Grupo familiar · '.$this->employee->fullName()" icon="bi-people" size="lg">
        <div class="modal-body">
            @error('employee')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <x-forms.section title="Datos del familiar" icon="bi-person">
                <div class="col-md-8">
                    <x-forms.input name="form.name" id="family-name" label="Nombres y apellidos" required maxlength="150" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.kinship" id="family-kinship" label="Parentesco" required placeholder="Seleccione"
                                    :options="HrCharacteristicOption::namesFor(FamilyMember::KINSHIP_CODE, $form->savedKinship)" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.document_type" id="family-document-type" label="Tipo de documento" placeholder="Sin documento"
                                    :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forPeople())" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.identification" id="family-identification" label="Identificación" maxlength="15" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="form.birth_date" id="family-birth-date" type="date" label="Fecha de nacimiento" required />
                </div>
            </x-forms.section>

            <x-forms.section title="Estudios y ocupación" icon="bi-mortarboard">
                <div class="col-md-6">
                    <x-forms.select name="form.education_level" id="family-education" label="Nivel educativo" placeholder="Seleccione"
                                    :options="HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE, $form->savedEducation)" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.profession" id="family-profession" label="Profesión" maxlength="150" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.occupation" id="family-occupation" label="Ocupación" maxlength="150" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.company" id="family-company" label="Empresa donde trabaja" maxlength="150" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.phone" id="family-phone" label="Teléfono" maxlength="20" />
                </div>
                @if ($this->canViewSensitive)
                    <div class="col-md-6">
                        <x-forms.input name="form.illness" id="family-illness" label="Enfermedad o condición de salud" maxlength="255"
                                       hint="Dato sensible: solo lo ven quienes tienen permiso." />
                    </div>
                @endif
            </x-forms.section>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

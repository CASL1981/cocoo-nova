@use('Modules\Administrative\App\Enums\SupplyType')

<div>
    <x-modal wire-model="show" :title="$form->criterion ? 'Editar criterio' : 'Agregar criterio'"
             subtitle="FO-400-37 · Criterios de evaluación de proveedores" icon="bi-clipboard-data" size="lg">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <x-forms.select name="form.supply_type" id="criterion-supply-type" label="Tipo de proveedor" required
                                    :options="SupplyType::options()" />
                </div>
                <div class="col-md-8">
                    <x-forms.input name="form.description" id="criterion-description" label="Descripción del bien o servicio" required
                                   maxlength="255" autocomplete="off" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.impact" id="criterion-impact" label="Impacto del proveedor" required
                                    :options="$this->impactOptions" placeholder="Seleccione…" hint="Entre paréntesis, el puntaje del formato." />
                </div>
                <div class="col-md-8">
                    <x-forms.searchable-select name="form.follow_up" id="criterion-follow-up" label="Seguimiento y control" required
                                               :options="$this->followUpOptions" placeholder="Seleccione…"
                                               hint="Las opciones se administran en Características." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

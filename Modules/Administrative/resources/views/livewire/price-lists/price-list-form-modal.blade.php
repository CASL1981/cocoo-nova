<div>
    <x-modal wire-model="show" :title="$form->list ? 'Editar lista de precios' : 'Agregar lista de precios'"
             subtitle="Valores antes de IVA por proveedor" icon="bi-tags" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-12">
                    <x-forms.searchable-select name="form.provider_id" id="price-list-provider" label="Proveedor" required
                                               :options="$this->providerOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-12">
                    <x-forms.input name="form.name" id="price-list-name" label="Nombre" required maxlength="100" autocomplete="off"
                                   class="text-uppercase" hint="Ej. LISTA 2026." />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.valid_from" id="price-list-valid-from" label="Vigente desde" type="date" required />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.valid_to" id="price-list-valid-to" label="Vigente hasta" type="date"
                                   hint="Vacío = sin fecha de fin." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

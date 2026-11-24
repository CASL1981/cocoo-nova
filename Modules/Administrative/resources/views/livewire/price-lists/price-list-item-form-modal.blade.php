<div>
    <x-modal wire-model="show" :title="$form->item ? 'Editar precio' : 'Agregar precio'"
             subtitle="Valor unitario antes de IVA" icon="bi-tag" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-12">
                    <x-forms.searchable-select name="form.article_id" id="price-item-article" label="Artículo" required
                                               :options="$this->articleOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-7">
                    <x-forms.money name="form.unit_price" id="price-item-unit-price" label="Valor unitario (antes de IVA)" required />
                </div>
                <div class="col-md-5">
                    <x-forms.select name="form.vat_rate" id="price-item-vat" label="IVA" required :options="$this->vatOptions" placeholder="Seleccione…"
                                    hint="Tarifas de Utilidades → Características." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

<div>
    <x-modal wire-model="show" title="Orden de compra libre" subtitle="Para compras fuera de las requisiciones; las líneas se agregan en el detalle" icon="bi-receipt" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-12">
                    <x-forms.searchable-select name="providerId" id="purchase-order-provider" label="Proveedor" required
                                               :options="$this->providerOptions()" placeholder="Buscar proveedor…"
                                               hint="Solo proveedores con vinculación administrativa activa." />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="observations" id="purchase-order-observations" label="Observaciones" rows="3" />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="save" submit-label="Crear orden" submit-icon="bi-plus-lg" />
        </x-slot:footer>
    </x-modal>
</div>

{{-- Modal del formato de clientes (CustomerFormModal): los campos están en partials/customer-form-fields. --}}
<div>
    <x-modal wire-model="show" :title="$form->version ? 'Editar cliente' : 'Registrar cliente'"
             :subtitle="$form->version ? 'Versión '.$form->version->number.' · '.$form->version->request_type->label() : 'Vinculación de cliente (FO-300-14 natural · FO-300-36 jurídica)'"
             icon="bi-person-lines-fill" size="xl">
        <div class="modal-body">
            @include('sales::livewire.customers.partials.customer-form-fields', ['portal' => false])
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

{{-- Modal del FO-300-01 (ProviderFormModal): los campos están en partials/provider-form-fields. --}}
<div>
    <x-modal wire-model="show" :title="$updateLinkageId ? 'Actualizar proveedor aprobado' : ($form->version ? 'Editar proveedor (FO-300-01)' : 'Registrar proveedor (FO-300-01)')"
             :subtitle="$updateLinkageId ? 'Actualización de datos (FO-300-01)' : ($form->version ? 'Versión '.$form->version->number.' · '.$form->version->request_type->label() : 'Vinculación de proveedor')"
             icon="bi-person-vcard" :size="$updateLinkageId ? 'md' : 'xl'">
        @if ($updateLinkageId)
            {{-- Proveedor aprobado: modificarlo exige abrir la actualización (nueva versión en Borrador). --}}
            <div class="modal-body">
                <div class="alert alert-info d-flex gap-2 mb-0">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <div>
                        El proveedor está aprobado: sus datos vigentes no se modifican. Para cambiarlos se abre una
                        <strong>actualización</strong> (nueva versión en Borrador, copiada de la vigente) que pasa de nuevo
                        por verificación y aprobación. La versión vigente sigue activa mientras tanto.
                    </div>
                </div>
            </div>
            <x-slot:footer>
                <x-forms.modal-actions submit="startUpdate" submit-label="Abrir actualización" submit-icon="bi-arrow-repeat" />
            </x-slot:footer>
        @else
        <div class="modal-body">
            @include('livewire.providers.partials.provider-form-fields', ['portal' => false])
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
        @endif
    </x-modal>
</div>

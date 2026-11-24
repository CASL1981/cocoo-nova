<div>
    <x-modal wire-model="show" :title="$form->activity ? 'Editar actividad económica' : 'Agregar actividad económica'"
             subtitle="Código CIIU Rev. 4 A.C. (DIAN)" icon="bi-briefcase" size="md">
        <div class="modal-body">
            @if ($form->codeLocked)
                <div class="alert alert-info py-2 small" role="alert">
                    <i class="bi bi-lock me-1"></i>
                    El código no se puede cambiar: la actividad ya está en uso en proveedores. La descripción sí se puede corregir.
                </div>
            @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <x-forms.input name="form.code" id="ciiu-code" label="Código" required inputmode="numeric" maxlength="4"
                                   :readonly="$form->codeLocked" autocomplete="off" hint="Cuatro dígitos (ej. 4645, 0010)." />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="form.description" id="ciiu-description" label="Descripción" required rows="3" />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

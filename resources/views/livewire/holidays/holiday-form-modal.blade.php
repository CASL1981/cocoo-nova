<div>
    <x-modal wire-model="show" :title="$form->holiday ? 'Editar festivo' : 'Agregar festivo'"
             subtitle="No cuenta como día hábil en los plazos" icon="bi-calendar-event" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-5">
                    <x-forms.input name="form.date" id="holiday-date" label="Fecha" type="date" required />
                </div>
                <div class="col-md-7">
                    <x-forms.input name="form.name" id="holiday-name" label="Nombre" required maxlength="150" autocomplete="off"
                                   hint="Ej. Día de la Independencia." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

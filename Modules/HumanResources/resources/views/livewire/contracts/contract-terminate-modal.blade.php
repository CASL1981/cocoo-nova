<div>
    <x-modal wire-model="show" title="Terminar contrato" :subtitle="$summary" icon="bi-door-closed" size="md">
        <div class="modal-body">
            <p class="small text-muted">El contrato terminado queda en consulta. Para inactivar al empleado (retiro) primero termina su contrato.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.input name="retiredOn" id="contract-retired-on" type="date" label="Fecha de retiro" required />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="retirementReason" id="contract-retirement-reason" label="Motivo del retiro" required rows="3" maxlength="300" />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="terminate" submit-label="Terminar contrato" submit-icon="bi-door-closed" target="terminate" />
        </x-slot:footer>
    </x-modal>
</div>

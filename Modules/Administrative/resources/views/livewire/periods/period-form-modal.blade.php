<div>
    <x-modal wire-model="show" :title="$periodId ? 'Editar período' : 'Agregar período'"
             subtitle="Fechas de corte y revisión del período" icon="bi-calendar3" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.input name="startMonth" id="period-start-month" label="Mes de inicio" type="month" required />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="months" id="period-months" label="Duración" required :options="$this->monthOptions()" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="cutoffOn" id="period-cutoff" label="Fecha de corte" type="date"
                                   hint="Vacío = día de corte del mes anterior al inicio, corrido al siguiente día hábil. Los pedidos se reciben desde el día 1 de ese mes." />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="reviewDeadlineOn" id="period-review" label="Plazo de revisión" type="date"
                                   hint="Vacío = días hábiles de revisión después del corte." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

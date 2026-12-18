@use('Modules\HumanResources\App\Enums\EvaluationType')

<div>
    <x-modal wire-model="show" :title="$lineId ? 'Editar evaluación' : 'Agregar evaluación'"
             :subtitle="'Evaluaciones · '.$this->employee->fullName()" icon="bi-clipboard-check">
        <div class="modal-body">
            @error('employee')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.select name="form.type" id="evaluation-type" label="Tipo" required :options="EvaluationType::options()" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.evaluated_on" id="evaluation-date" type="date" label="Fecha de evaluación" required />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.period_start" id="evaluation-period-start" type="date" label="Inicio del período" required />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.period_end" id="evaluation-period-end" type="date" label="Fin del período" required />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.result" id="evaluation-result" type="number" step="0.01" min="1" max="5" label="Resultado"
                                   required model-modifier="live.debounce.300ms" hint="De 1.00 a 5.00, con hasta dos decimales." />
                </div>
                <div class="col-md-6">
                    <span class="form-label d-block">Interpretación</span>
                    <div id="evaluation-interpretation" class="evaluation-interpretation">
                        @if ($this->level)
                            <span class="badge {{ $this->level->color->badgeClass() }}">{{ $this->level->name }}</span>
                        @elseif (trim($form->result) !== '')
                            <span class="text-danger small">Ningún nivel cubre este resultado.</span>
                        @else
                            <span class="text-muted small">Se calcula al escribir el resultado.</span>
                        @endif
                    </div>
                    <div class="form-text">{{ $this->levelsHint ?: 'No hay niveles de evaluación activos.' }}</div>
                </div>
            </div>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

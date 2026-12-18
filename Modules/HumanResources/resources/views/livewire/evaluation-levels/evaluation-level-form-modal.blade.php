@use('Modules\HumanResources\App\Enums\EvaluationLevelColor')

<div>
    <x-modal wire-model="show" :title="$levelId ? 'Editar nivel de evaluación' : 'Agregar nivel de evaluación'"
             subtitle="Rango de resultados de 1.00 a 5.00, ambos extremos incluidos" icon="bi-sliders" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-8">
                    <x-forms.input name="form.name" id="evaluation-level-name" label="Nombre" required maxlength="100" />
                </div>
                <div class="col-md-4">
                    <x-forms.select name="form.color" id="evaluation-level-color" label="Color" required :options="EvaluationLevelColor::options()" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.min_result" id="evaluation-level-min" type="number" step="0.01" min="1" max="5" label="Desde" required
                                   hint="Ej. 3.00" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="form.max_result" id="evaluation-level-max" type="number" step="0.01" min="1" max="5" label="Hasta" required
                                   hint="Ej. 4.00" />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions />
        </x-slot:footer>
    </x-modal>
</div>

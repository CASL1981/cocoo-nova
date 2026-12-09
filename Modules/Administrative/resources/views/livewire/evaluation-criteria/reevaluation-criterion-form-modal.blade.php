<div>
    <x-modal wire-model="show" :title="$form->criterion ? 'Editar criterio de reevaluación' : 'Agregar criterio de reevaluación'"
             subtitle="FO-400-38 · Criterios para la calificación de desempeño" icon="bi-sliders" size="lg">
        <div class="modal-body">
            <x-forms.section title="Criterio" icon="bi-sliders">
                <div class="col-md-2">
                    <x-forms.input name="form.sort_order" id="reevaluation-criterion-order" label="Orden" type="number" min="1" required />
                </div>
                <div class="col-md-7">
                    <x-forms.input name="form.name" id="reevaluation-criterion-name" label="Nombre" required maxlength="150" autocomplete="off" />
                </div>
                <div class="col-md-3">
                    <x-forms.input name="form.weight" id="reevaluation-criterion-weight" label="Peso (sobre 100)" type="number" min="1" max="100" required
                                   hint="Los activos suman 100." />
                </div>
                <div class="col-12">
                    <x-forms.input name="form.description" id="reevaluation-criterion-description" label="Qué evalúa" maxlength="255"
                                   hint="Ej. Entrega en el tiempo pactado." />
                </div>
            </x-forms.section>

            <x-forms.section title="Parámetros y escala" icon="bi-bar-chart-steps"
                             description="De menor a mayor desempeño; la escala alta es la máxima del criterio. Las escalas intermedias (ej. 2 y 3) pueden llevar descripción opcional.">
                @php
                    // Filas de menor a mayor: bajo, intermedias hasta el medio, medio, intermedias hasta el alto, alto.
                    // Con escalas inválidas no hay intermedias y los tres parámetros siempre se muestran.
                    $intermediates = $form->intermediateScales();
                    $mid = (int) $form->mid_value;
                    $rows = [['low', null]];

                    foreach (array_filter($intermediates, fn ($value) => $value < $mid) as $value) {
                        $rows[] = ['intermediate', $value];
                    }

                    $rows[] = ['mid', null];

                    foreach (array_filter($intermediates, fn ($value) => $value > $mid) as $value) {
                        $rows[] = ['intermediate', $value];
                    }

                    $rows[] = ['high', null];

                    $anchors = [
                        'low' => ['label' => 'Parámetro bajo', 'min' => 0],
                        'mid' => ['label' => 'Parámetro medio', 'min' => 0],
                        'high' => ['label' => 'Parámetro alto', 'min' => 1],
                    ];
                @endphp

                @foreach ($rows as [$row, $scale])
                    @if ($row === 'intermediate')
                        <div class="col-md-9" wire:key="reevaluation-criterion-intermediate-{{ $scale }}">
                            <x-forms.input name="form.intermediate_labels.{{ $scale }}" id="reevaluation-criterion-intermediate-{{ $scale }}"
                                           label="Parámetro intermedio (opcional)" maxlength="150" />
                        </div>
                        <div class="col-md-3" wire:key="reevaluation-criterion-intermediate-scale-{{ $scale }}">
                            <label class="form-label">Escala</label>
                            <input type="text" class="form-control" value="{{ $scale }}" disabled aria-label="Escala intermedia {{ $scale }}">
                        </div>
                    @else
                        <div class="col-md-9" wire:key="reevaluation-criterion-{{ $row }}-label">
                            <x-forms.input name="form.{{ $row }}_label" id="reevaluation-criterion-{{ $row }}-label" :label="$anchors[$row]['label']" required maxlength="150" />
                        </div>
                        <div class="col-md-3" wire:key="reevaluation-criterion-{{ $row }}-value">
                            <x-forms.input name="form.{{ $row }}_value" id="reevaluation-criterion-{{ $row }}-value" label="Escala" type="number"
                                           :min="$anchors[$row]['min']" max="10" model-modifier="live.blur" required />
                        </div>
                    @endif
                @endforeach
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions target="save" />
        </x-slot:footer>
    </x-modal>
</div>

{{-- Hoja de vida → Datos demográficos (dato sensible). --}}
<div id="employee-demographics">
    @unless ($this->editable)
        <div class="alert alert-secondary py-2 small" role="alert">
            <i class="bi bi-lock me-1" aria-hidden="true"></i> Solo consulta: el empleado no está activo o no tienes permiso para editar.
        </div>
    @endunless

    <fieldset @disabled(! $this->editable)>
        <x-forms.section title="SARLAFT" icon="bi-shield-check" description="Dato sensible: solo lo ven quienes tienen permiso.">
            <div class="col-md-6">
                <x-forms.checkbox name="isPep" id="demographics-pep" label="Es persona expuesta políticamente (PEP)" />
            </div>
            <div class="col-md-6">
                <x-forms.checkbox name="managesPublicResources" id="demographics-public-resources" label="Administra recursos públicos" />
            </div>
        </x-forms.section>

        <x-forms.section title="Población especial" icon="bi-people" description="Marca los grupos a los que pertenece el empleado; ninguno si no aplica.">
            @foreach ($this->groupOptions as $index => $group)
                <div class="col-md-4" wire:key="population-group-{{ $index }}">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="demographics-group-{{ $index }}" value="{{ $group }}" wire:model="populationGroups">
                        <label class="form-check-label" for="demographics-group-{{ $index }}">{{ $group }}</label>
                    </div>
                </div>
            @endforeach
        </x-forms.section>
    </fieldset>

    @if ($this->editable)
        <div class="d-flex justify-content-end mt-3">
            <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save" id="demographics-save">
                <span wire:loading wire:target="save" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                <i class="bi bi-check-lg" wire:loading.remove wire:target="save" aria-hidden="true"></i> Actualizar
            </button>
        </div>
    @endif
</div>

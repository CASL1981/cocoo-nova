{{-- Grupo básico familiar PEP del cliente (natural y jurídica). Variables: $version, $editing y $relationships (opciones de parentesco). --}}
@use('App\Enums\IdentityDocumentType')
<x-document.lines title="Grupo básico familiar PEP" icon="bi-people" entry-title="Agregar familiar o relacionado PEP" id="customer-pep-relatives">
    @if ($editing)
        <x-slot:entry>
            <form wire:submit="addRelative" class="row g-3 align-items-start">
                <div class="col-lg-2 col-md-4">
                    <x-forms.select name="relativeForm.document_type" id="customer-relative-type" label="Tipo de documento" required
                                    :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forPeople())" />
                </div>
                <div class="col-lg-2 col-md-4"><x-forms.input name="relativeForm.identification" id="customer-relative-id" label="Número de documento" required /></div>
                <div class="col-lg-4 col-md-4"><x-forms.input name="relativeForm.name" id="customer-relative-name" label="Nombres y apellidos" required /></div>
                <div class="col-lg-2 col-md-4">
                    <x-forms.select name="relativeForm.relationship" id="customer-relative-relationship" label="Parentesco o relación" required
                                    :options="$relationships" placeholder="Seleccione" />
                </div>
                <div class="col-lg-2 col-md-4 d-flex align-items-end">
                    <x-forms.checkbox name="relativeForm.is_pep" id="customer-relative-is-pep" label="Es PEP" model-modifier="live" />
                </div>
                @if ($this->relativeForm->is_pep)
                    <div class="col-lg-4 col-md-4"><x-forms.input name="relativeForm.public_office" id="customer-relative-office" label="Cargo del PEP" required /></div>
                    <div class="col-lg-2 col-md-4">
                        <x-forms.input name="relativeForm.pep_ends_on" id="customer-relative-ends" label="Fin del cargo PEP" type="date" hint="Vacío si sigue vigente." />
                    </div>
                @endif
                <div class="col-lg-2 document-entry-actions">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addRelative">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar
                    </button>
                </div>
            </form>
        </x-slot:entry>
    @endif

    <div class="table-responsive border rounded document-lines-table">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th class="col-fit">Documento</th><th>Nombres y apellidos</th><th>Parentesco o relación</th>
                    <th class="col-fit">Es PEP</th><th>Cargo del PEP</th><th class="col-fit">Fin del cargo</th><th class="col-fit text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($version->pepRelatives as $relative)
                    <tr wire:key="customer-relative-{{ $relative->id }}">
                        <td class="text-nowrap">{{ $relative->document_type->value }} {{ $relative->identification }}</td>
                        <td>{{ $relative->name }}</td>
                        <td>{{ $relative->relationship }}</td>
                        <td>{{ $relative->is_pep ? 'Sí' : 'No' }}</td>
                        <td>{{ $relative->public_office ?? '-' }}</td>
                        <td class="text-nowrap">{{ $relative->is_pep ? ($relative->pep_ends_on?->format('d/m/Y') ?? 'Vigente') : '-' }}</td>
                        <td class="text-end">
                            @if ($editing)
                                <x-tooltip text="Quitar familiar">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar familiar"
                                            x-on:click="confirmAction({ title: 'Quitar familiar', text: '¿Quitar este familiar PEP del formato?' }).then(() => $wire.removeRelative({{ $relative->id }})).catch(() => {})">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </x-tooltip>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-document.empty-row colspan="7" text="Sin familiares PEP registrados" hint="Solo si es PEP o tiene relación con un PEP." />
                @endforelse
            </tbody>
        </table>
    </div>
</x-document.lines>

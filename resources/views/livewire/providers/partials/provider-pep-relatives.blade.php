{{-- Grupo básico familiar PEP del FO-300-01 (trait EditsProviderVersionLines). Lo usan el detalle interno y la página del proveedor. --}}
{{-- Variables: $version (ProviderVersion con sus líneas), $editing (bool: se puede modificar) y $options (listas de Características). --}}
@use('App\Enums\IdentityDocumentType')
@php $naturalRelatives = $version->isNatural(); @endphp
<x-document.lines title="Grupo básico familiar PEP" icon="bi-people" entry-title="Agregar familiar PEP">
    @if ($editing)
        <x-slot:entry>
            <form wire:submit="addRelative" class="row g-3 align-items-start">
                <div class="col-lg-2 col-md-4">
                    <x-forms.select name="relativeForm.document_type" id="relative-type" label="Tipo de identificación" required
                                    :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forPeople())" placeholder="Seleccione" />
                </div>
                <div class="col-lg-2 col-md-4"><x-forms.input name="relativeForm.identification" id="relative-id" label="Número de documento" required /></div>
                <div class="col-lg-4 col-md-4"><x-forms.input name="relativeForm.name" id="relative-name" label="Nombres y apellidos" required /></div>
                <div class="col-lg-2 col-md-4">
                    <x-forms.select name="relativeForm.relationship" id="relative-relationship" label="Parentesco" required
                                    :options="$options['relationship']" placeholder="Seleccione" />
                </div>
                @if ($naturalRelatives)
                    <div class="col-lg-2 col-md-4 d-flex align-items-end">
                        <x-forms.checkbox name="relativeForm.is_pep" id="relative-is-pep" label="Es PEP" model-modifier="live" />
                    </div>
                    @if ($relativeForm->is_pep)
                        <div class="col-lg-4 col-md-4"><x-forms.input name="relativeForm.public_office" id="relative-office" label="Cargo del PEP" required /></div>
                        <div class="col-lg-2 col-md-4">
                            <x-forms.input name="relativeForm.pep_ends_on" id="relative-ends" label="Fin del cargo PEP" type="date" hint="Vacío si sigue vigente." />
                        </div>
                    @endif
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
                    <th class="col-fit">Documento</th><th>Nombres y apellidos</th><th>Parentesco</th>
                    @if ($naturalRelatives)<th class="col-fit">Es PEP</th><th>Cargo del PEP</th><th class="col-fit">Fin del cargo</th>@endif
                    <th class="col-fit text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($version->pepRelatives as $relative)
                    <tr wire:key="relative-{{ $relative->id }}">
                        <td class="text-nowrap">{{ trim($relative->document_type?->value.' '.$relative->identification) ?: '-' }}</td>
                        <td>{{ $relative->name }}</td>
                        <td>{{ $relative->relationship }}</td>
                        @if ($naturalRelatives)
                            <td>{{ $relative->is_pep ? 'Sí' : 'No' }}</td>
                            <td>{{ $relative->public_office ?? '-' }}</td>
                            <td class="text-nowrap">{{ $relative->is_pep ? ($relative->pep_ends_on?->format('d/m/Y') ?? 'Vigente') : '-' }}</td>
                        @endif
                        <td class="text-end">
                            @if ($editing)
                                <x-tooltip text="Quitar familiar">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar familiar"
                                            x-on:click="confirmAction({ title: 'Quitar familiar', text: '¿Quitar este familiar PEP de la versión?' }).then(() => $wire.removeRelative({{ $relative->id }})).catch(() => {})">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </x-tooltip>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-document.empty-row :colspan="$naturalRelatives ? 7 : 4" text="Sin familiares PEP registrados" />
                @endforelse
            </tbody>
        </table>
    </div>
</x-document.lines>

{{-- Accionistas del cliente persona jurídica (5 % o más). Variables: $version (CustomerVersion con sus líneas) y $editing (bool). --}}
@use('App\Enums\IdentityDocumentType')
<x-document.lines title="Propietarios, consorciados o accionistas (5 % o más)" icon="bi-diagram-2" entry-title="Agregar accionista" id="customer-shareholders">
    @if ($editing)
        <x-slot:entry>
            <form wire:submit="addShareholder" class="row g-3 align-items-start">
                <div class="col-lg-2 col-md-4">
                    <x-forms.select name="shareholderForm.document_type" id="customer-shareholder-type" label="Tipo" required model-modifier="live"
                                    :options="IdentityDocumentType::optionsFor(IdentityDocumentType::forShareholders())" />
                </div>
                <div class="col-lg-2 col-md-4"><x-forms.input name="shareholderForm.identification" id="customer-shareholder-id" label="Identificación" required /></div>
                <div class="col-lg-4 col-md-4"><x-forms.input name="shareholderForm.name" id="customer-shareholder-name" label="Nombre completo o razón social" required /></div>
                <div class="col-lg-2 col-md-4"><x-forms.input name="shareholderForm.ownership_percentage" id="customer-shareholder-pct" label="%" type="number" step="0.01" min="5" max="100" required /></div>
                @if ($this->shareholderForm->requiresLegalRepresentative())
                    <div class="col-lg-4 col-md-6"><x-forms.input name="shareholderForm.legal_representative_name" id="customer-shareholder-rep" label="Representante legal" required /></div>
                    <div class="col-lg-2 col-md-6"><x-forms.input name="shareholderForm.legal_representative_identification" id="customer-shareholder-rep-id" label="Identificación del RL" required /></div>
                @endif
                <div class="col-lg-2 document-entry-actions">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addShareholder">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar
                    </button>
                </div>
            </form>
        </x-slot:entry>
    @endif

    <div class="table-responsive border rounded document-lines-table">
        <table class="table align-middle">
            <thead><tr><th class="col-fit">Documento</th><th>Nombre o razón social</th><th>Representante legal</th><th class="col-fit">Identificación RL</th><th class="col-fit text-end">%</th><th class="col-fit text-end">Acciones</th></tr></thead>
            <tbody>
                @forelse ($version->shareholders as $shareholder)
                    <tr wire:key="customer-shareholder-{{ $shareholder->id }}">
                        <td class="text-nowrap">{{ $shareholder->document_type->value }} {{ $shareholder->identification }}</td>
                        <td>{{ $shareholder->name }}</td>
                        <td>{{ $shareholder->legal_representative_name ?? '-' }}</td>
                        <td class="text-nowrap">{{ $shareholder->legal_representative_identification ?? '-' }}</td>
                        <td class="text-end">{{ $shareholder->ownership_percentage === null ? 'No informado' : number_format((float) $shareholder->ownership_percentage, 2) }}</td>
                        <td class="text-end">
                            @if ($editing)
                                <x-tooltip text="Quitar accionista">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar accionista"
                                            x-on:click="confirmAction({ title: 'Quitar accionista', text: '¿Quitar este accionista del formato?' }).then(() => $wire.removeShareholder({{ $shareholder->id }})).catch(() => {})">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </x-tooltip>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-document.empty-row colspan="6" text="Sin accionistas registrados" hint="Personas jurídicas de derecho privado: participación directa o indirecta de 5 % o más." />
                @endforelse
            </tbody>
        </table>
    </div>
</x-document.lines>

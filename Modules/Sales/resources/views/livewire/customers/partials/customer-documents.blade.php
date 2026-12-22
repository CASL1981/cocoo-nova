{{-- Anexos del formato de clientes. Variables: $version, $editing y $documentTypes (opciones de customer_document_type). --}}
@use('Modules\Sales\App\Models\CustomerDocument')
<x-document.lines title="Documentos anexos" icon="bi-paperclip" entry-title="Cargar anexo" entry-icon="bi-upload" id="customer-documents">
    @if ($editing)
        <x-slot:entry>
            <form wire:submit="addDocument" class="row g-3 align-items-start">
                <div class="col-lg-4 col-md-6">
                    <x-forms.select name="documentForm.type" id="customer-document-type-select" label="Tipo de anexo" required
                                    :options="$documentTypes" placeholder="Seleccione" model-modifier="live" />
                </div>
                @php $dated = CustomerDocument::requiresIssueDate($this->documentForm->type); @endphp
                @if ($dated)
                    <div class="col-lg-2 col-md-6"><x-forms.input name="documentForm.issued_on" id="customer-document-issued" label="Fecha del documento" type="date" required /></div>
                @endif
                <div class="col-lg-4 col-md-8">
                    <x-forms.field id="customer-document-file" name="documentForm.file" label="Archivo" required :hint="$dated ? 'Solo PDF; máximo 5 MB.' : 'PDF, JPG o PNG; máximo 5 MB.'">
                        <input id="customer-document-file" type="file" wire:model="documentForm.file" accept="{{ $dated ? '.pdf' : '.pdf,.jpg,.jpeg,.png' }}"
                               @class(['form-control', 'is-invalid' => $errors->has('documentForm.file')])>
                    </x-forms.field>
                </div>
                <div class="col-lg-2 document-entry-actions">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addDocument,documentForm.file">
                        <i class="bi bi-upload" aria-hidden="true"></i> Cargar
                    </button>
                </div>
            </form>
        </x-slot:entry>
    @endif

    <div class="table-responsive border rounded document-lines-table">
        <table class="table align-middle">
            <thead><tr><th>Tipo</th><th>Archivo</th><th class="col-fit">Fecha del documento</th><th class="col-fit">Cargado</th><th class="col-fit text-end">Acciones</th></tr></thead>
            <tbody>
                @forelse ($version->documents as $document)
                    <tr wire:key="customer-document-{{ $document->id }}">
                        <td>
                            {{ $document->type }}
                            @if ($expiry = $document->expiryMessage())
                                <span class="badge bg-danger ms-1">Vencido</span>
                                <div class="small text-danger">{{ $expiry }}</div>
                            @endif
                        </td>
                        <td class="text-break">{{ $document->original_name }}</td>
                        <td class="text-nowrap">{{ $document->issued_on?->format('d/m/Y') ?? '-' }}</td>
                        <td class="text-nowrap">{{ $document->created_at->format('d/m/Y') }} · {{ $document->uploader?->fullName() ?? 'El cliente' }}</td>
                        <td class="text-end">
                            <div class="table-actions-group">
                                <x-tooltip text="Descargar">
                                    <button type="button" wire:click="downloadDocument({{ $document->id }})" class="btn btn-sm btn-outline-primary btn-table-icon" aria-label="Descargar anexo">
                                        <i class="bi bi-download"></i>
                                    </button>
                                </x-tooltip>
                                @if ($editing)
                                    <x-tooltip text="Quitar anexo">
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar anexo"
                                                x-on:click="confirmAction({ title: 'Quitar anexo', text: '¿Quitar este anexo del formato?' }).then(() => $wire.removeDocument({{ $document->id }})).catch(() => {})">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </x-tooltip>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-document.empty-row colspan="5" text="Sin anexos"
                                          hint="Documento de identificación, cámara de comercio (máx. 3 meses), RUT y, para entidades públicas, el acuerdo de creación." />
                @endforelse
            </tbody>
        </table>
    </div>
</x-document.lines>

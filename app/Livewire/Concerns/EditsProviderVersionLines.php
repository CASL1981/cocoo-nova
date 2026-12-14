<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Providers\ManageProviderVersionLines;
use App\Livewire\Forms\ProviderDocumentForm;
use App\Livewire\Forms\ProviderPepRelativeForm;
use App\Livewire\Forms\ProviderShareholderForm;
use App\Models\ProviderVersion;
use App\Models\User;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Líneas del Borrador del FO-300-01: accionistas, grupo familiar PEP y anexos (vistas
 * livewire.providers.partials.provider-{shareholders,pep-relatives,documents}).
 *
 * Lo usan el detalle interno (ProviderShow) y la página del proveedor sin usuario (ProviderPortal, 2026-12-11).
 * Cada componente define quién puede modificar (authorizeLines), sobre qué versión (linesVersion), a nombre de
 * quién quedan los anexos (linesUploader: null = el proveedor) y cómo se recarga la pantalla (refreshLines).
 * Las reglas de cada línea viven en ManageProviderVersionLines (solo versiones en Borrador).
 */
trait EditsProviderVersionLines
{
    public ProviderShareholderForm $shareholderForm;

    public ProviderPepRelativeForm $relativeForm;

    public ProviderDocumentForm $documentForm;

    /** Autoriza modificar las líneas (lanza AuthorizationException o 403 si no puede). */
    abstract protected function authorizeLines(): void;

    /** Versión en Borrador cuyas líneas se modifican (ValidationException si no hay). */
    abstract protected function linesVersion(): ProviderVersion;

    /** Usuario que carga los anexos; null = el proveedor desde el enlace. */
    abstract protected function linesUploader(): ?User;

    /** Recarga lo que muestra la pantalla después de un cambio. */
    abstract protected function refreshLines(): void;

    /**
     * Al cambiar el tipo de documento del accionista a uno distinto de NIT se descarta el
     * representante legal: solo lo lleva una persona jurídica.
     */
    public function updatedShareholderFormDocumentType(): void
    {
        if (! $this->shareholderForm->requiresLegalRepresentative()) {
            $this->shareholderForm->legal_representative_name = null;
            $this->shareholderForm->legal_representative_identification = null;
        }
    }

    /** Agrega un accionista; el total ≤ 100 % lo valida ManageProviderVersionLines. */
    public function addShareholder(ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->shareholderForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addShareholder($this->linesVersion(), $data);
            $this->shareholderForm->reset();
        }, 'shareholderForm');
    }

    /** Quita un accionista; findOrFail sobre la versión en Borrador evita borrar líneas ajenas. */
    public function removeShareholder(int $shareholderId, ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removeShareholder($this->linesVersion()->shareholders()->findOrFail($shareholderId)));
    }

    /** Agrega un familiar PEP; en jurídica se descartan los campos de natural. */
    public function addRelative(ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->relativeForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addPepRelative($this->linesVersion(), $data);
            $this->relativeForm->reset();
        }, 'relativeForm');
    }

    /** Quita un familiar PEP. */
    public function removeRelative(int $relativeId, ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removePepRelative($this->linesVersion()->pepRelatives()->findOrFail($relativeId)));
    }

    /** Adjunta un anexo; el archivo va al disco privado de anexos. */
    public function addDocument(ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->documentForm->payload();
        $file = $this->documentForm->file;

        $this->runLine(function () use ($lines, $data, $file): void {
            $lines->addDocument($this->linesVersion(), $data, $file, $this->linesUploader());
            $this->documentForm->reset();
        }, 'documentForm');
    }

    /** Quita un anexo. */
    public function removeDocument(int $documentId, ManageProviderVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removeDocument($this->linesVersion()->documents()->findOrFail($documentId)));
    }

    /**
     * Ejecuta un cambio de línea; los errores de negocio se muestran en el formulario indicado
     * (ej. "ownership_percentage" → "shareholderForm.ownership_percentage") y también como aviso.
     * Una llave que ya trae punto se deja tal cual.
     */
    private function runLine(Closure $change, ?string $formName = null): void
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $key = $formName && ! str_contains($field, '.') ? "{$formName}.{$field}" : $field;
                $this->addError($key, $messages[0]);
            }

            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        }

        $this->refreshLines();
    }
}

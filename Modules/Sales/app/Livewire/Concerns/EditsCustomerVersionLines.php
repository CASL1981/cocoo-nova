<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Concerns;

use App\Models\User;
use Closure;
use Illuminate\Validation\ValidationException;
use Modules\Sales\App\Actions\ManageCustomerVersionLines;
use Modules\Sales\App\Livewire\Forms\CustomerDocumentForm;
use Modules\Sales\App\Livewire\Forms\CustomerPepRelativeForm;
use Modules\Sales\App\Livewire\Forms\CustomerShareholderForm;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Líneas del Borrador del formato de clientes: accionistas, grupo familiar PEP y anexos (vistas
 * sales::livewire.customers.partials.customer-{shareholders,pep-relatives,documents}).
 *
 * Lo usan el detalle interno (customers.show) y la página del cliente sin usuario (enlace del cliente, fase 3).
 * Cada componente define quién puede modificar (authorizeLines), sobre qué versión (linesVersion), a nombre de quién
 * quedan los anexos (linesUploader: null = el cliente) y cómo se recarga la pantalla (refreshLines). Las reglas de
 * cada línea viven en ManageCustomerVersionLines (solo versiones en Borrador).
 */
trait EditsCustomerVersionLines
{
    public CustomerShareholderForm $shareholderForm;

    public CustomerPepRelativeForm $relativeForm;

    public CustomerDocumentForm $documentForm;

    /** Autoriza modificar las líneas (lanza AuthorizationException o 403 si no puede). */
    abstract protected function authorizeLines(): void;

    /** Versión en Borrador cuyas líneas se modifican (ValidationException si no hay). */
    abstract protected function linesVersion(): CustomerVersion;

    /** Usuario que carga los anexos; null = el cliente desde el enlace. */
    abstract protected function linesUploader(): ?User;

    /** Recarga lo que muestra la pantalla después de un cambio. */
    abstract protected function refreshLines(): void;

    /** Al dejar de ser NIT se descarta el representante legal del accionista. */
    public function updatedShareholderFormDocumentType(): void
    {
        if (! $this->shareholderForm->requiresLegalRepresentative()) {
            $this->shareholderForm->legal_representative_name = null;
            $this->shareholderForm->legal_representative_identification = null;
        }
    }

    /** Agrega un accionista; el total ≤ 100 % lo valida ManageCustomerVersionLines. */
    public function addShareholder(ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->shareholderForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addShareholder($this->linesVersion(), $data);
            $this->shareholderForm->reset();
        }, 'shareholderForm');
    }

    public function removeShareholder(int $shareholderId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removeShareholder($this->linesVersion()->shareholders()->findOrFail($shareholderId)));
    }

    public function addRelative(ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->relativeForm->payload();

        $this->runLine(function () use ($lines, $data): void {
            $lines->addPepRelative($this->linesVersion(), $data);
            $this->relativeForm->reset();
        }, 'relativeForm');
    }

    public function removeRelative(int $relativeId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removePepRelative($this->linesVersion()->pepRelatives()->findOrFail($relativeId)));
    }

    public function addDocument(ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $data = $this->documentForm->payload();
        $file = $this->documentForm->file;

        if ($file === null) {
            return;
        }

        $this->runLine(function () use ($lines, $data, $file): void {
            $lines->addDocument($this->linesVersion(), $data, $file, $this->linesUploader());
            $this->documentForm->reset();
        }, 'documentForm');
    }

    public function removeDocument(int $documentId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizeLines();
        $this->runLine(fn () => $lines->removeDocument($this->linesVersion()->documents()->findOrFail($documentId)));
    }

    /** Ejecuta un cambio de línea; los errores de negocio van al formulario de la línea y como aviso. */
    private function runLine(Closure $change, ?string $formName = null): void
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($formName && ! str_contains($field, '.') ? "{$formName}.{$field}" : $field, $messages[0]);
            }

            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        }

        $this->refreshLines();
    }
}

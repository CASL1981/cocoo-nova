<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use App\Models\ProviderVersionDocument;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

/**
 * Carga de un anexo del formato FO-300-01 (PDF o imagen, máximo 5 MB).
 *
 * Lo usa ProviderFormModal; el archivo lo guarda ManageProviderVersionLines y aquí solo se valida.
 */
final class ProviderDocumentForm extends Form
{
    use SanitizesPayload;

    /** Tamaño máximo del anexo en kilobytes (5120 KB = 5 MB). */
    public const MAX_SIZE_KB = 5120;

    // Nombre de la opción de la característica provider_document_type (se guarda el texto).
    public string $type = '';

    // Fecha de expedición; solo obligatoria para la cámara de comercio.
    public ?string $issued_on = null;

    public ?TemporaryUploadedFile $file = null;

    /**
     * La fecha de expedición no puede ser futura; el tipo debe ser una opción activa.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            // Tipos activos de la característica de anexos (Utilidades → Características).
            'type' => ['required', 'string', Rule::in(CharacteristicOption::forCharacteristicCode(ProviderVersionDocument::TYPE_CHARACTERISTIC_CODE)->keys()->all())],
            // Cámara de comercio y RUT exigen la fecha del documento para controlar su vigencia (3 meses y 30 días).
            'issued_on' => [ProviderVersionDocument::requiresIssueDate($this->type) ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            // Cámara de comercio y RUT solo en PDF (2026-12-11); los demás anexos también en imagen.
            'file' => ['required', 'file', ProviderVersionDocument::requiresPdf($this->type) ? 'mimes:pdf' : 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_SIZE_KB],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['type' => 'tipo de anexo', 'issued_on' => 'fecha del documento', 'file' => 'archivo'];
    }

    /**
     * Datos del anexo sin el archivo (que se guarda aparte).
     *
     * @return array{type: string, issued_on: ?string}
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        return ['type' => $data['type'], 'issued_on' => $data['issued_on'] ?? null];
    }
}

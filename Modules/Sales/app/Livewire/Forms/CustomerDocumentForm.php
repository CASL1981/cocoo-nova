<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;
use Modules\Sales\App\Models\CustomerDocument;

/** Carga de un anexo del formato de clientes (tipo de la característica customer_document_type). */
final class CustomerDocumentForm extends Form
{
    use SanitizesPayload;

    public const MAX_SIZE_KB = 5120;

    public string $type = '';

    // Fecha del documento; obligatoria para la cámara de comercio (vigencia de 3 meses).
    public ?string $issued_on = null;

    public ?TemporaryUploadedFile $file = null;

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $dated = CustomerDocument::requiresIssueDate($this->type);

        return [
            'type' => ['required', 'string', Rule::in(CharacteristicOption::forCharacteristicCode(CustomerDocument::TYPE_CHARACTERISTIC_CODE)->keys()->all())],
            'issued_on' => [$dated ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
            // La cámara de comercio solo en PDF; los demás anexos también en imagen.
            'file' => ['required', 'file', $dated ? 'mimes:pdf' : 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_SIZE_KB],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['type' => 'tipo de anexo', 'issued_on' => 'fecha del documento', 'file' => 'archivo'];
    }

    /** @return array{type: string, issued_on: ?string} */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        return ['type' => $data['type'], 'issued_on' => $data['issued_on'] ?? null];
    }
}

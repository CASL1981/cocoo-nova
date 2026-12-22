<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Forms;

use App\Enums\IdentityDocumentType;
use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Sales\App\Models\CustomerShareholder;

/**
 * Captura en línea de un accionista del cliente persona jurídica (5 % o más). Que la suma no pase de 100 % lo
 * controla ManageCustomerVersionLines al agregar.
 */
final class CustomerShareholderForm extends Form
{
    use SanitizesPayload;

    public string $document_type = 'CC';

    public string $identification = '';

    public string $name = '';

    public ?string $legal_representative_name = null;

    public ?string $legal_representative_identification = null;

    public string $ownership_percentage = '';

    /** El accionista es una persona jurídica (NIT) y debe registrar su representante legal. */
    public function requiresLegalRepresentative(): bool
    {
        return $this->document_type === IdentityDocumentType::Nit->value;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $representative = $this->requiresLegalRepresentative() ? 'required' : 'prohibited';

        return [
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forShareholders()))],
            'identification' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'legal_representative_name' => [$representative, 'nullable', 'string', 'min:3', 'max:255'],
            'legal_representative_identification' => [$representative, 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'ownership_percentage' => ['required', 'numeric', 'min:'.CustomerShareholder::MIN_OWNERSHIP_PERCENTAGE, 'max:100'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'legal_representative_name.required' => 'El accionista con NIT es una persona jurídica: ingrese el nombre de su representante legal.',
            'legal_representative_identification.required' => 'El accionista con NIT es una persona jurídica: ingrese la cédula de su representante legal.',
            'legal_representative_name.prohibited' => 'Solo un accionista con NIT (persona jurídica) lleva representante legal.',
            'legal_representative_identification.prohibited' => 'Solo un accionista con NIT (persona jurídica) lleva representante legal.',
            'identification.regex' => 'La identificación solo admite letras y números.',
            'legal_representative_identification.regex' => 'La identificación solo admite letras y números.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'document_type' => 'tipo de documento', 'identification' => 'identificación', 'name' => 'nombre o razón social',
            'legal_representative_name' => 'representante legal', 'legal_representative_identification' => 'cédula del representante legal',
            'ownership_percentage' => 'participación',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

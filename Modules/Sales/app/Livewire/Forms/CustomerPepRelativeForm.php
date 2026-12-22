<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Forms;

use App\Enums\IdentityDocumentType;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Captura en línea de un familiar del grupo básico familiar PEP, o de la persona PEP con quien el cliente tiene
 * relación ("Es PEP", cargo y fin del cargo). Igual en los formatos natural y jurídico.
 */
final class CustomerPepRelativeForm extends Form
{
    use SanitizesPayload;

    public string $document_type = 'CC';

    public string $identification = '';

    public string $name = '';

    // Opción de la característica de parentescos (CustomerVersion::RELATIONSHIP_CHARACTERISTIC_CODE).
    public string $relationship = '';

    public bool $is_pep = false;

    public ?string $public_office = null;

    // Vacío = el cargo PEP sigue vigente.
    public ?string $pep_ends_on = null;

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forPeople()))],
            'identification' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'relationship' => ['required', Rule::in(CharacteristicOption::forCharacteristicCode(CustomerVersion::RELATIONSHIP_CHARACTERISTIC_CODE)->keys()->all())],
            'is_pep' => ['boolean'],
            'public_office' => [$this->is_pep ? 'required' : 'nullable', 'string', 'max:150'],
            'pep_ends_on' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'document_type' => 'tipo de documento', 'identification' => 'número de documento', 'name' => 'nombres y apellidos',
            'relationship' => 'parentesco o relación', 'public_office' => 'cargo del PEP', 'pep_ends_on' => 'fin del cargo PEP',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

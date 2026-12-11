<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\IdentityDocumentType;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use App\Models\ProviderVersion;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Captura en línea de un familiar PEP del grupo básico familiar: tipo y número de documento,
 * nombres y apellidos y parentesco (todos obligatorios, como el formato).
 *
 * Persona natural (FO-300-01 V10): además Es PEP, cargo del PEP (obligatorio si es PEP) y fin del
 * cargo (vacío = vigente). En jurídica esos campos se descartan (ManageProviderVersionLines).
 */
final class ProviderPepRelativeForm extends Form
{
    use SanitizesPayload;

    // Por defecto cédula de ciudadanía, el documento más común del familiar.
    public ?string $document_type = 'CC';

    public ?string $identification = null;

    public string $name = '';

    // Opción de la característica de parentescos (ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE).
    public string $relationship = '';

    // Solo natural: el familiar es la persona PEP con quien el proveedor tiene relación.
    public bool $is_pep = false;

    public ?string $public_office = null;

    // Vacío = el cargo PEP sigue vigente.
    public ?string $pep_ends_on = null;

    /**
     * Solo documentos de personas naturales (sin NIT); el cargo se exige únicamente si is_pep.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forPeople()))],
            'identification' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z]+$/'],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'relationship' => ['required', Rule::in(CharacteristicOption::forCharacteristicCode(ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE)->keys()->all())],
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
            'relationship' => 'parentesco', 'public_office' => 'cargo del PEP', 'pep_ends_on' => 'fin del cargo PEP',
        ];
    }

    /**
     * Datos validados y saneados del familiar, listos para ManageProviderVersionLines::addPepRelative.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Enums\IdentityDocumentType;
use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario de un familiar (hoja de vida → Grupo familiar). Parentesco y nivel educativo son opciones de Talento
 * Humano → Características (se guarda el texto; se conserva el ya guardado aunque se haya inactivado).
 */
final class FamilyMemberForm extends Form
{
    use SanitizesPayload;

    // Textos guardados del familiar en edición, para conservarlos en las listas aunque la opción se haya inactivado.
    public ?string $savedKinship = null;

    public ?string $savedEducation = null;

    public string $document_type = '';

    public string $identification = '';

    public string $name = '';

    public string $kinship = '';

    public string $birth_date = '';

    public string $education_level = '';

    public string $profession = '';

    public string $occupation = '';

    public string $company = '';

    public string $phone = '';

    public string $illness = '';

    public function setMember(FamilyMember $member): void
    {
        $this->document_type = $member->document_type->value ?? '';
        $this->identification = (string) $member->identification;
        $this->name = $member->name;
        $this->kinship = $this->savedKinship = $member->kinship;
        $this->birth_date = $member->birth_date->format('Y-m-d');
        $this->education_level = (string) ($this->savedEducation = $member->education_level);
        $this->profession = (string) $member->profession;
        $this->occupation = (string) $member->occupation;
        $this->company = (string) $member->company;
        $this->phone = (string) $member->phone;
        $this->illness = (string) $member->illness;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'document_type' => ['nullable', 'required_with:identification', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forPeople()))],
            'identification' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.]{3,15}$/'],
            'name' => ['required', 'string', 'max:150'],
            'kinship' => ['required', Rule::in(array_keys(HrCharacteristicOption::namesFor(FamilyMember::KINSHIP_CODE, $this->savedKinship)))],
            'birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'education_level' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE, $this->savedEducation)))],
            'profession' => ['nullable', 'string', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'illness' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['document_type' => 'tipo de documento', 'identification' => 'identificación', 'name' => 'nombre', 'kinship' => 'parentesco',
            'birth_date' => 'fecha de nacimiento', 'education_level' => 'nivel educativo', 'profession' => 'profesión',
            'occupation' => 'ocupación', 'company' => 'empresa', 'phone' => 'teléfono', 'illness' => 'enfermedad'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

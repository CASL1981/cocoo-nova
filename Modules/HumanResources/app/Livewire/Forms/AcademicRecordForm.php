<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario de un registro académico (hoja de vida). Si se graduó, la fecha de grado es obligatoria y no futura.
 */
final class AcademicRecordForm extends Form
{
    use SanitizesPayload;

    public ?string $savedLevel = null;

    public ?string $savedModality = null;

    public string $education_level = '';

    public string $academic_modality = '';

    public bool $graduated = false;

    public string $degree = '';

    public string $institution = '';

    public string $duration = '';

    public string $completion_date = '';

    public string $professional_card = '';

    public function setRecord(AcademicRecord $record): void
    {
        $this->education_level = $this->savedLevel = $record->education_level;
        $this->academic_modality = (string) ($this->savedModality = $record->academic_modality);
        $this->graduated = $record->graduated;
        $this->degree = (string) $record->degree;
        $this->institution = $record->institution;
        $this->duration = (string) $record->duration;
        $this->completion_date = (string) $record->completion_date?->format('Y-m-d');
        $this->professional_card = (string) $record->professional_card;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'education_level' => ['required', Rule::in(array_keys(HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE, $this->savedLevel)))],
            'academic_modality' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(AcademicRecord::MODALITY_CODE, $this->savedModality)))],
            'graduated' => ['boolean'],
            'degree' => ['nullable', 'string', 'max:200'],
            'institution' => ['required', 'string', 'max:200'],
            'duration' => ['nullable', 'string', 'max:50'],
            'completion_date' => [$this->graduated ? 'required' : 'nullable', 'date', ...($this->graduated ? ['before_or_equal:today'] : [])],
            'professional_card' => ['nullable', 'string', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['education_level' => 'nivel educativo', 'academic_modality' => 'modalidad', 'graduated' => 'graduado',
            'degree' => 'título', 'institution' => 'institución', 'duration' => 'duración',
            'completion_date' => $this->graduated ? 'fecha de grado' : 'fecha de terminación', 'professional_card' => 'tarjeta profesional'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Enums\GeographicLevel;
use App\Models\GeographicLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Computed;
use Modules\HumanResources\App\Actions\SaveWorkExperience;
use Modules\HumanResources\App\Livewire\Forms\WorkExperienceForm;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Models\WorkExperience;

/**
 * Modal de una experiencia laboral (hoja de vida). Guarda con SaveWorkExperience.
 */
final class WorkExperienceFormModal extends EmployeeResumeFormModal
{
    public WorkExperienceForm $form;

    protected function lineClass(): string
    {
        return WorkExperience::class;
    }

    protected function eventPrefix(): string
    {
        return 'work-experience';
    }

    protected function label(): string
    {
        return 'Registro de experiencia';
    }

    protected function fillForm(Model $line): void
    {
        if ($line instanceof WorkExperience) {
            $this->form->setExperience($line);
        }
    }

    protected function persist(?Model $line): Model
    {
        return app(SaveWorkExperience::class)->execute($this->employee, $this->form->payload(), $line instanceof WorkExperience ? $line : null, $this->canViewSensitive);
    }

    protected function resetForm(): void
    {
        $this->form->reset();
    }

    /** Al cambiar el departamento se limpia la ciudad (el select dependiente se recrea solo). */
    public function updatedFormDepartmentId(): void
    {
        $this->form->municipality_id = '';
    }

    /**
     * Departamentos de Colombia.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function departmentOptions(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::Department, GeographicLocation::colombiaId());
    }

    /**
     * Ciudades del departamento elegido, más la ya guardada.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function cityOptions(): array
    {
        return GeographicLocation::childOptions(GeographicLevel::City, $this->form->department_id, $this->form->municipality_id);
    }

    /**
     * Tipos de contrato activos de la característica hr_contract_type, más el ya guardado.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function contractTypeOptions(): array
    {
        return HrCharacteristicOption::namesFor(WorkExperience::CONTRACT_TYPE_CODE, $this->form->savedContractType);
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.work-experience-form-modal');
    }
}

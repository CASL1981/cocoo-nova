<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Actions\SaveAcademicRecord;
use Modules\HumanResources\App\Livewire\Forms\AcademicRecordForm;
use Modules\HumanResources\App\Models\AcademicRecord;

/**
 * Modal de un registro académico (hoja de vida). Guarda con SaveAcademicRecord.
 */
final class AcademicRecordFormModal extends EmployeeResumeFormModal
{
    public AcademicRecordForm $form;

    protected function lineClass(): string
    {
        return AcademicRecord::class;
    }

    protected function eventPrefix(): string
    {
        return 'academic-record';
    }

    protected function label(): string
    {
        return 'Registro académico';
    }

    protected function fillForm(Model $line): void
    {
        if ($line instanceof AcademicRecord) {
            $this->form->setRecord($line);
        }
    }

    protected function persist(?Model $line): Model
    {
        return app(SaveAcademicRecord::class)->execute($this->employee, $this->form->payload(), $line instanceof AcademicRecord ? $line : null);
    }

    protected function resetForm(): void
    {
        $this->form->reset();
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.academic-record-form-modal');
    }
}

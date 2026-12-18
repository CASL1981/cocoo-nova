<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Actions\SaveFamilyMember;
use Modules\HumanResources\App\Livewire\Forms\FamilyMemberForm;
use Modules\HumanResources\App\Models\FamilyMember;

/**
 * Modal de un familiar (hoja de vida). Guarda con SaveFamilyMember.
 */
final class FamilyMemberFormModal extends EmployeeResumeFormModal
{
    public FamilyMemberForm $form;

    protected function lineClass(): string
    {
        return FamilyMember::class;
    }

    protected function eventPrefix(): string
    {
        return 'family-member';
    }

    protected function label(): string
    {
        return 'Familiar';
    }

    protected function fillForm(Model $line): void
    {
        if ($line instanceof FamilyMember) {
            $this->form->setMember($line);
        }
    }

    protected function persist(?Model $line): Model
    {
        return app(SaveFamilyMember::class)->execute($this->employee, $this->form->payload(), $line instanceof FamilyMember ? $line : null, $this->canViewSensitive);
    }

    protected function resetForm(): void
    {
        $this->form->reset();
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.family-member-form-modal');
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Contracts;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Models\Contract;

/**
 * Modal de terminar un contrato: fecha de retiro (igual o posterior al ingreso) y motivo. Escucha
 * open-contract-terminate (contractId) y emite contract-saved. Policy terminate (employee-contracts-process).
 */
final class ContractTerminateModal extends Component
{
    use ManagesModal, Notifies;

    #[Locked]
    public ?int $contractId = null;

    public string $retiredOn = '';

    public string $retirementReason = '';

    /** Nombre del empleado y tipo, para el subtítulo. */
    public string $summary = '';

    #[On('open-contract-terminate')]
    public function openTerminate(int $contractId): void
    {
        $contract = Contract::query()->findOrFail($contractId);
        Gate::authorize('terminate', $contract);

        $this->openModal();
        $this->contractId = $contract->id;
        $this->summary = $contract->full_name.' · '.$contract->contract_type->label();
        $this->retiredOn = now()->format('Y-m-d');
    }

    protected function resetModalState(): void
    {
        $this->reset('contractId', 'retiredOn', 'retirementReason', 'summary');
        $this->resetErrorBag();
    }

    public function terminate(ContractWorkflow $workflow): void
    {
        $contract = Contract::query()->findOrFail((int) $this->contractId);
        Gate::authorize('terminate', $contract);

        $this->validate([
            'retiredOn' => ['required', 'date'],
            'retirementReason' => ['required', 'string', 'max:300'],
        ], [], ['retiredOn' => 'fecha de retiro', 'retirementReason' => 'motivo del retiro']);

        try {
            $workflow->terminate($contract, $this->retiredOn, $this->retirementReason);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'retirement_reason' ? 'retirementReason' : 'retiredOn', $messages[0]);
            }

            return;
        }

        $this->dispatch('contract-saved', contractId: $contract->id);
        $this->toastSuccess('Contrato terminado');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('humanresources::livewire.contracts.contract-terminate-modal');
    }
}

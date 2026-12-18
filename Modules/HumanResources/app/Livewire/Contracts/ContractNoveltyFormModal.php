<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Contracts;

use App\Enums\Status;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\ServicePoint;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\HumanResources\App\Actions\SaveContractNovelty;
use Modules\HumanResources\App\Livewire\Forms\ContractNoveltyForm;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Modal de agregar y editar la seguridad social y novedad de un contrato. Escucha open-contract-novelty-create y
 * open-contract-novelty-edit (noveltyId); emite contract-novelty-saved. Escribe con SaveContractNovelty. Al agregar
 * propone los datos de la última novedad (o del contrato si es la primera).
 *
 * @property-read Contract $contract
 */
final class ContractNoveltyFormModal extends Component
{
    use ManagesModal, Notifies;

    public ContractNoveltyForm $form;

    #[Locked]
    public int $contractId;

    // Novedad en edición (null = nueva); solo la asigna el servidor.
    #[Locked]
    public ?int $noveltyId = null;

    public function mount(int $contractId): void
    {
        $this->contractId = $contractId;
    }

    #[Computed]
    public function contract(): Contract
    {
        return Contract::query()->findOrFail($this->contractId);
    }

    #[On('open-contract-novelty-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', [ContractNovelty::class, $this->contract]);

        $this->openModal();
        $this->form->withSalary = true;
        $last = ContractNovelty::query()->where('contract_id', $this->contractId)->orderByDesc('starts_on')->first();
        $this->form->proposeFrom($this->contract, $last);
    }

    #[On('open-contract-novelty-edit')]
    public function openEdit(int $noveltyId): void
    {
        $novelty = $this->findNovelty($noveltyId);
        Gate::authorize('update', $novelty);

        $this->openModal();
        $this->noveltyId = $novelty->id;
        $this->form->withSalary = Gate::allows('viewSalary', Contract::class);
        $this->form->setNovelty($novelty);

        if (! $this->form->withSalary) {
            $this->form->salary = null;
        }
    }

    public function save(SaveContractNovelty $action): void
    {
        $novelty = $this->noveltyId === null ? null : $this->findNovelty($this->noveltyId);
        $novelty ? Gate::authorize('update', $novelty) : Gate::authorize('create', [ContractNovelty::class, $this->contract]);

        try {
            $action->execute($this->contract, $this->form->payload(), $novelty);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(str_starts_with($field, 'form.') ? $field : "form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('hr_contract_novelties.save_failed', ['id' => $this->noveltyId, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar la novedad. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('contract-novelty-saved');
        $this->toastSuccess($novelty ? 'Novedad actualizada' : 'Novedad agregada exitosamente');
        $this->closeModal();
    }

    protected function resetModalState(): void
    {
        $this->noveltyId = null;
        $this->form->reset();
        $this->resetErrorBag();
    }

    /** Novedad del contrato (no eliminada); otra o de otro contrato → 404. */
    private function findNovelty(int $noveltyId): ContractNovelty
    {
        return ContractNovelty::query()->where('contract_id', $this->contractId)->findOrFail($noveltyId);
    }

    /**
     * Cargos activos, más el de la novedad en edición.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function positionOptions(): array
    {
        $current = $this->form->position_id === '' ? null : (int) $this->form->position_id;

        return HrCharacteristicOption::query()
            ->whereHas('characteristic', fn (Builder $query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->where(fn (Builder $query) => $query->where('status', Status::Active)->when($current, fn (Builder $inner) => $inner->orWhere('id', $current)))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function servicePointOptions(): array
    {
        return ServicePoint::query()->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (ServicePoint $point): array => [$point->id => "{$point->code} · {$point->name}"])->all();
    }

    public function render(): View
    {
        return view('humanresources::livewire.contracts.contract-novelty-form-modal');
    }
}

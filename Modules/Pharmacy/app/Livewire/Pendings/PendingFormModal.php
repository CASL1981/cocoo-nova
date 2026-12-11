<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Livewire\Pendings;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\CharacteristicOption;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Pharmacy\App\Actions\SavePending;
use Modules\Pharmacy\App\Enums\PendingType;
use Modules\Pharmacy\App\Livewire\Forms\PendingForm;
use Modules\Pharmacy\App\Models\Pending;

/**
 * Modal de creación y edición del encabezado de pendientes.
 *
 * Eventos: escucha 'open-pending-create' y 'open-pending-edit' (parámetro pendingId),
 * que emite x-table.actions de pharmacy::pages.pending-index; al guardar emite
 * 'pending-saved' para que el listado se refresque.
 */
final class PendingFormModal extends Component
{
    use ManagesModal, Notifies;

    public PendingForm $form;

    /** Abre el modal vacío para un pendiente nuevo (permiso pendings-create). */
    #[On('open-pending-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Pending::class);
        $this->openModal();

        // Por defecto el destino es la sede del solicitante.
        $this->form->destination_id = (string) $this->actor()->service_point_id;
    }

    /**
     * Abre un pendiente para editarlo. PendingPolicy::update exige que no esté Terminado,
     * el permiso pendings-update y que el destino sea la sede del usuario (Oficina Principal, todas).
     */
    #[On('open-pending-edit')]
    public function openEdit(int $pendingId): void
    {
        $pending = Pending::findOrFail($pendingId);
        Gate::authorize('update', $pending);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $this->form->setPending($pending);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /**
     * Tipos del enum PendingType para el select (valor => etiqueta).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function typeOptions(): array
    {
        return PendingType::options();
    }

    /**
     * Sedes no eliminadas como "código - nombre".
     * Solo Oficina Principal ve todas; el resto únicamente su propia sede.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function destinationOptions(): array
    {
        $actor = $this->actor();

        return ServicePoint::query()
            ->unless($actor->worksAtHeadquarters(), fn (Builder $query) => $query->whereKey($actor->service_point_id))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (ServicePoint $point) => [$point->id => "{$point->code} - {$point->name}"])
            ->all();
    }

    /**
     * Opciones activas de cada característica usada en el formulario (texto => texto:
     * se guarda el texto de la opción, no su id).
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function characteristicOptions(): array
    {
        return [
            'category' => CharacteristicOption::forCharacteristicCode(Pending::CATEGORY_CHARACTERISTIC_CODE)->all(),
            'eps' => CharacteristicOption::forCharacteristicCode(Pending::EPS_CHARACTERISTIC_CODE)->all(),
            'contracting_modality' => CharacteristicOption::forCharacteristicCode(Pending::CONTRACTING_MODALITY_CHARACTERISTIC_CODE)->all(),
            'invoicing_method' => CharacteristicOption::forCharacteristicCode(Pending::INVOICING_METHOD_CHARACTERISTIC_CODE)->all(),
        ];
    }

    /**
     * Revalida el permiso, valida el formulario (un error de validación detiene aquí y se
     * muestra en el campo) y guarda con SavePending. Un error de base de datos se registra
     * en el log y se avisa con un toast sin cerrar el modal.
     */
    public function save(SavePending $savePending): void
    {
        $pending = $this->form->pending;
        $pending ? Gate::authorize('update', $pending) : Gate::authorize('create', Pending::class);

        try {
            $savePending->execute($this->form->payload(), $this->actor(), $pending);
        } catch (QueryException $e) {
            Log::error('pendings.save_failed', ['id' => $pending?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el pendiente. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('pending-saved');
        $this->toastSuccess($pending ? 'Pendiente actualizado' : 'Pendiente creado exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('pharmacy::livewire.pendings.pending-form-modal');
    }

    /** Usuario autenticado (las rutas exigen sesión, nunca es null aquí). */
    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}

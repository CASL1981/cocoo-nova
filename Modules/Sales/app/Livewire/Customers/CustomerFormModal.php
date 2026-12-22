<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Customers;

use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Models\GeographicLocation;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Sales\App\Actions\SaveCustomerVersion;
use Modules\Sales\App\Livewire\Concerns\ProvidesCustomerFormOptions;
use Modules\Sales\App\Livewire\Forms\CustomerForm;
use Modules\Sales\App\Models\Customer;

/**
 * Modal del formato de clientes (FO-300-14 natural / FO-300-36 jurídica): registra un cliente nuevo o edita su
 * Borrador, incluido el espacio reservado de la empresa.
 *
 * Eventos que escucha: open-customer-create y open-customer-edit (customerId). Emite customer-saved. Autoriza con
 * CustomerPolicy: create y update (formato en Borrador). Un cliente nuevo navega a su detalle para cargar accionistas,
 * familiares PEP y anexos.
 */
final class CustomerFormModal extends Component
{
    use ManagesModal, Notifies, ProvidesCustomerFormOptions;

    public CustomerForm $form;

    /** Abre el registro de un cliente nuevo: contactos vacíos y Colombia como país. */
    #[On('open-customer-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', Customer::class);

        $this->openModal();
        $this->form->contacts = CustomerForm::emptyContacts();
        $this->form->country_id = (string) GeographicLocation::colombiaId();
    }

    /**
     * Carga el Borrador del cliente (exige update: formato en Borrador). Con permiso pero sin Borrador (formato en
     * revisión, aprobado o cliente eliminado) avisa el motivo en vez de responder 403.
     */
    #[On('open-customer-edit')]
    public function openEdit(int $customerId): void
    {
        $customer = Customer::withTrashed()->with('openVersion')->findOrFail($customerId);

        if (Gate::denies('update', $customer) && auth()->user()?->can('customers-update') && ($reason = $customer->editBlockReason()) !== null) {
            $this->toastError($reason);

            return;
        }

        Gate::authorize('update', $customer);

        // El modal se abre (y resetea) antes de poblar el formulario (lección #3).
        $this->openModal();
        $version = $customer->openVersion()->with(['customer', 'contacts', 'economicActivity'])->firstOrFail();
        $this->form->setVersion($version);
        $this->fillActivitySearch($version);
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->reset('activitySearch');
        $this->resetErrorBag();
    }

    /**
     * Guarda con SaveCustomerVersion (calcula PEP y riesgo). Un cliente nuevo queda Pendiente con su formato en
     * Borrador y se abre su detalle; una edición emite customer-saved y cierra.
     */
    public function save(SaveCustomerVersion $action): void
    {
        $version = $this->form->version;

        if ($version !== null) {
            Gate::authorize('update', Customer::query()->with('openVersion')->findOrFail($version->customer_id));
        } else {
            Gate::authorize('create', Customer::class);
        }

        $payload = $this->form->payload();

        try {
            $saved = $action->execute($payload['data'], $payload['contacts'], $payload['internal'], $version);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError("form.{$field}", $messages[0]);
            }

            return;
        } catch (QueryException $e) {
            Log::error('customers.save_failed', ['version' => $version?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el cliente. Inténtalo de nuevo.');

            return;
        }

        if ($version === null) {
            $this->toastSuccess('Cliente registrado en Borrador');
            $this->redirectRoute('customers.show', ['customer' => $saved->customer_id], navigate: true);

            return;
        }

        $this->dispatch('customer-saved');
        $this->toastSuccess('Borrador actualizado');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('sales::livewire.customers.customer-form-modal');
    }
}

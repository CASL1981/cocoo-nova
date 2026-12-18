<?php

namespace App\Livewire\Users;

use App\Actions\SaveUser;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Forms\UserForm;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de creación y edición de usuarios.
 *
 * Escucha: 'open-user-create' (sin parámetros) y 'open-user-edit' (parámetro userId).
 * Emite: 'user-saved' (sin parámetros), que refresca user-index. Permisos: users-create / -update.
 * La contraseña no se captura aquí: al crear, SaveUser genera una temporal y obliga a cambiarla.
 * Todo usuario es un empleado (2026-12-16): la identificación trae del empleado nombres, correo, cargo, proceso y sede.
 */
class UserFormModal extends Component
{
    use ManagesModal, Notifies;

    public UserForm $form;

    #[On('open-user-create')]
    public function openCreate(): void
    {
        Gate::authorize('create', User::class);
        $this->openModal();
    }

    #[On('open-user-edit')]
    public function openEdit(int $userId): void
    {
        $user = User::findOrFail($userId);
        Gate::authorize('update', $user);

        $this->openModal();
        $this->form->setUser($user);
    }

    /** Al digitar la identificación se busca el empleado: se limpia el error anterior para mostrar el resultado nuevo. */
    public function updated(string $property): void
    {
        if ($property === 'form.identification') {
            $this->resetErrorBag('form.identification');
        }
    }

    protected function resetModalState(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    /** Valida y guarda con SaveUser (el rol de Spatie lo sincroniza UserObserver); errores de BD: log + toast. */
    public function save(SaveUser $saveUser): void
    {
        $user = $this->form->user;
        $user ? Gate::authorize('update', $user) : Gate::authorize('create', User::class);

        try {
            $saveUser->execute($this->form->payload(), $user, employee: $this->form->employee());
        } catch (QueryException $e) {
            Log::error('users.save_failed', ['user_id' => $user?->getKey(), 'error' => $e->getMessage()]);
            $this->toastError('No se pudo guardar el usuario. Inténtalo de nuevo.');

            return;
        }

        $this->dispatch('user-saved');
        $this->toastSuccess($user ? 'Usuario actualizado' : 'Usuario creado exitosamente');
        $this->closeModal();
    }

    public function render(): View
    {
        return view('livewire.users.user-form-modal');
    }
}

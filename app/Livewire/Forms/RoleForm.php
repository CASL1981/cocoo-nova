<?php

namespace App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use App\Models\Role;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Formulario del nombre de un rol (RoleFormModal). Los permisos se editan en RolePermissionsModal.
 */
class RoleForm extends Form
{
    use SanitizesPayload;

    // Rol en edición; null al crear.
    public ?Role $role = null;

    public string $name = '';

    // Guard de Spatie: 'web' por defecto, el único que usa la aplicación. No se valida
    // ni se muestra: va directo al payload.
    public string $guard_name = 'web';

    /**
     * Nombre único por guard (máx. 100 caracteres).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')
                    ->where(fn ($q) => $q->where('guard_name', $this->guard_name))
                    ->ignore($this->role),
            ],
        ];
    }

    /** Carga el rol para editar. */
    public function setRole(Role $role): void
    {
        $this->role = $role;
        $this->name = $role->name;
        $this->guard_name = $role->guard_name;
    }

    /**
     * Nombre validado más guard_name para SaveRole.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize([...$this->validate(), 'guard_name' => $this->guard_name]);
    }
}

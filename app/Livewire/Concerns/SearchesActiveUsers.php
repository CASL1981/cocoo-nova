<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\UserStatus;
use App\Models\User;
use Livewire\Attributes\Computed;

/**
 * Buscador de usuarios activos para <x-forms.search-select> (directores, reemplazos).
 *
 * El componente define selectUser() para guardar el id elegido en su formulario;
 * la validación del id se hace siempre en el Form del servidor.
 *
 * En la vista: <x-forms.search-select search="userSearch" select="selectUser"
 * :results="$this->userResults">. Al escribir cambia $userSearch y se recalcula userResults;
 * al elegir se llama selectUser('id'). El componente limpia $userSearch en resetModalState().
 */
trait SearchesActiveUsers
{
    /** Texto escrito en el buscador; al elegir se reemplaza por la etiqueta del usuario. */
    public string $userSearch = '';

    /** Guarda el id elegido (llega como texto desde el navegador) en el formulario del componente. */
    abstract public function selectUser(string $id): void;

    /**
     * Hasta 15 usuarios activos que coinciden con el texto (nombre, apellido,
     * identificación o correo). Sin texto lista los primeros por nombre, para que
     * el campo se despliegue al enfocarlo como un Select2.
     * Devuelve id => "Nombre Apellido · cédula", ordenado por nombre.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function userResults(): array
    {
        return $this->activeUserOptions($this->userSearch);
    }

    /**
     * Hasta 15 usuarios activos que coinciden con el texto; sirve para un segundo buscador en el
     * mismo componente (ej. oficial de cumplimiento suplente).
     * Busca con User::search() (coincidencia parcial en nombre, apellido, correo o identificación);
     * solo usuarios con estado Activo; límite 15 para que la lista no crezca sin control.
     *
     * @return array<int, string>
     */
    protected function activeUserOptions(string $term): array
    {
        $term = trim($term);

        return User::query()->search($term)
            ->where('status', UserStatus::Active)
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'lastname', 'identification'])
            ->mapWithKeys(fn (User $user) => [$user->id => self::userLabel($user)])
            ->all();
    }

    /** Texto visible de un usuario en el buscador (ej. "Ana Pérez · 1067123456"). */
    protected static function userLabel(User $user): string
    {
        return $user->fullName().' · '.$user->identification;
    }
}

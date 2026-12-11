<?php

namespace App\Livewire\Concerns;

/**
 * Id del usuario autenticado para armar claves de sesión por usuario:
 * #[Session(key: 'modulo.index.filterX-{authId}')] guarda filtros, orden, página y columnas
 * ocultas de cada usuario por separado (dos personas en el mismo equipo no se mezclan).
 *
 * El componente solo usa el trait; no declara nada más. 0 = sin sesión iniciada.
 */
trait HasAuthScopedSession
{
    public int $authId = 0;

    // Livewire llama automáticamente a "boot{NombreDelTrait}" — no hace falta invocarlo a mano.
    // boot corre en CADA petición (montaje y actualizaciones), antes de mount() e hydrate(),
    // así el id nunca depende del valor que envíe el navegador.
    public function bootHasAuthScopedSession(): void
    {
        $this->authId = (int) auth()->id();
    }
}

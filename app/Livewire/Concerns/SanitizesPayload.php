<?php

namespace App\Livewire\Concerns;

/**
 * Limpieza final de los datos validados de un Livewire\Form antes de entregarlos a la Action.
 * Uso estándar en el Form: payload() → return $this->sanitize($this->validate());
 */
trait SanitizesPayload
{
    /**
     * Convierte cadenas vacías en null y descarta claves opcionales (como password)
     * cuando vienen vacías, para no pisar un valor existente al editar.
     *
     * Ej. sanitize(['phone' => '', 'password' => ''], ['password']) → ['phone' => null]:
     * 'phone' queda en null (borra el teléfono) y 'password' desaparece (conserva la actual).
     * Una clave de $dropIfEmpty que ya venía en null también se descarta.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $dropIfEmpty
     * @return array<string, mixed>
     */
    protected function sanitize(array $data, array $dropIfEmpty = []): array
    {
        return collect($data)
            ->map(fn ($value) => $value === '' ? null : $value)
            ->reject(fn ($value, $key) => in_array($key, $dropIfEmpty, true) && $value === null)
            ->all();
    }
}

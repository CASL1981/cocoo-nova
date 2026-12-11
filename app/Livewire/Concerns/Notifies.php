<?php

namespace App\Livewire\Concerns;

/**
 * Mensajes emergentes (toasts) para el usuario.
 *
 * Despacha el evento de navegador 'toast' con los parámetros type ('success' | 'error') y
 * message, que pinta <x-toast-container> del layout. No guarda nada: se pierde al recargar.
 */
trait Notifies
{
    /** Toast verde de operación exitosa. */
    protected function toastSuccess(string $message): void
    {
        $this->dispatch('toast', type: 'success', message: $message);
    }

    /** Toast rojo de error o de acción rechazada. */
    protected function toastError(string $message): void
    {
        $this->dispatch('toast', type: 'error', message: $message);
    }
}

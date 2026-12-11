<?php

namespace App\Livewire\Concerns;

/**
 * Apertura y cierre de un modal <x-modal wire-model="show"> con limpieza de su estado.
 *
 * Qué declara el componente: resetModalState() (reinicia su Form, errores y datos auxiliares).
 * Orden obligatorio al abrir para editar: autorizar → openModal() → poblar el formulario
 * (openModal() limpia, así que poblar antes borraría los datos).
 */
trait ManagesModal
{
    /** Visibilidad del modal, sincronizada con el navegador. */
    public bool $show = false;

    // Hook de Livewire: solo corre cuando el CLIENTE cambia $show (Escape, clic afuera, botón X o
    // Cancelar, vía @entangle). Al cerrar desde el servidor, closeModal() limpia por su cuenta,
    // porque asignar la propiedad en PHP no dispara los hooks updated*.
    public function updatedShow(bool $value): void
    {
        if (! $value) {
            $this->resetModalState();
        }
    }

    /** Limpia lo que quedó de la apertura anterior y muestra el modal. */
    protected function openModal(): void
    {
        $this->resetModalState();
        $this->show = true;
    }

    /** Oculta el modal y limpia su estado (se usa tras guardar con éxito). */
    protected function closeModal(): void
    {
        $this->show = false;
        $this->resetModalState();
    }

    // Cada modal define qué debe limpiar (su Form object, errores, etc.)
    abstract protected function resetModalState(): void;
}

<?php

use App\Models\Characteristic;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Página contenedora de Características generales (Configuración). Solo autoriza y
 * monta el maestro-detalle: CharacteristicList (características) y
 * CharacteristicOptionList (opciones de la seleccionada), que se comunican por el
 * evento `characteristic-selected`. Toda la lógica de listado vive en esos componentes.
 */
new #[Layout('layouts.app')] #[Title('Características')] class extends Component
{
    /** Exige characteristics-read (habilidad viewAny de CharacteristicPolicy). */
    public function mount(): void
    {
        Gate::authorize('viewAny', Characteristic::class);
    }
};
?>

<div>
    <h4 class="mb-3">Características</h4>
    <div class="row g-3">
        {{-- Lado a lado desde pantallas medianas (portátil); en tableta o celular las opciones pasan debajo. --}}
        <div class="col-lg-6"><livewire:characteristics.characteristic-list /></div>
        <div class="col-lg-6"><livewire:characteristics.characteristic-option-list /></div>
    </div>
</div>

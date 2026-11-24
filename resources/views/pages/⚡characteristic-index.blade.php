<?php

use App\Models\Characteristic;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Características')] class extends Component
{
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

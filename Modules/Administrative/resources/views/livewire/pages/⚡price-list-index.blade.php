<?php

use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Administrative\App\Models\PriceList;

/**
 * Administrativo → Listas de precios: maestro (listas por proveedor) y detalle (precios antes de IVA).
 */
new #[Layout('layouts.app')] #[Title('Listas de precios')] class extends Component
{
    public function mount(): void
    {
        Gate::authorize('viewAny', PriceList::class);
    }
};
?>

<div>
    <h4 class="mb-3">Listas de precios</h4>
    <div class="row g-3">
        <div class="col-xxl-5"><livewire:administrative::price-lists.price-list-list /></div>
        <div class="col-xxl-7"><livewire:administrative::price-lists.price-list-item-list /></div>
    </div>
</div>

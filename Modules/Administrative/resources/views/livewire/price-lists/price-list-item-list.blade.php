<div>
    <div class="card h-100">
        <div class="card-header">
            <h5 class="card-title mb-0">Precios{{ $this->priceList ? ': '.$this->priceList->name : '' }}</h5>
            @if ($this->priceList)
                <p class="text-muted small mb-0">{{ $this->priceList->provider?->name }} · {{ $this->priceList->validityLabel() }} · valores antes de IVA</p>
            @endif
        </div>
        <div class="card-body">
            @if ($priceListId === null)
                <p class="text-muted text-center py-5 mb-0">Elige una lista a la izquierda para ver sus precios.</p>
            @else
                @if ($this->pricesLocked)
                    <div class="alert alert-warning py-2 small" role="alert" id="price-list-locked">
                        <i class="bi bi-lock me-1"></i>
                        {{ $this->priceList?->trashed() ? 'La lista está eliminada: restáurala para modificar sus precios.' : 'La lista está inactiva: sus precios no se modifican. Actívala para editarlos.' }}
                    </div>
                @endif

                <x-data-table :paginator="$this->items" :per-page-options="$this->perPageOptions()"
                              :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                    <x-slot:toolbar-right>
                        <x-table.actions module="price-lists" :model-class="\Modules\Administrative\App\Models\PriceListItem::class" :selected="$selected"
                                         :single-active="! $this->pricesLocked && $this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                         :create-event="$this->pricesLocked ? null : 'open-price-list-item-create'" edit-event="open-price-list-item-edit" edit-param="itemId"
                                         :toggle="false" :deletable="! $this->pricesLocked" :restorable="! $this->pricesLocked"
                                         :importable="! $this->pricesLocked" :import-errors="$importErrors" import-key-label="Código del artículo" />
                    </x-slot:toolbar-right>

                    <x-slot:before-table>
                        <x-table.selection-banner :page-ids="$this->items->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                                  :matching-count="$this->matchingSelectionCount($this->items->pluck('id')->all())" />
                    </x-slot:before-table>

                    <x-slot:head>
                        <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                      :page-ids="$this->items->pluck('id')->all()" :selected="$selected" />
                    </x-slot:head>

                    <x-slot:filters>
                        <x-table.filters :columns="$this->columns()" />
                    </x-slot:filters>

                    @forelse ($this->items as $item)
                        <tr wire:key="price-item-{{ $item->id }}" class="{{ $this->rowStatusClass($item) }}">
                            <x-table.row-checkbox :id="$item->id" :selected="$selected" />
                            <td class="text-nowrap">{{ $item->article?->code }} @if ($item->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                            <td>{{ $item->article?->name }} <span class="small text-body-secondary">· {{ $item->article?->unit }}</span></td>
                            <td class="text-end text-nowrap">$ {{ number_format((float) $item->unit_price, 2, ',', '.') }}</td>
                            <td class="text-end text-nowrap">{{ \App\Support\VatRates::label($item->vat_rate) }}</td>
                            <td class="text-end text-nowrap">$ {{ number_format($item->priceWithVat(), 2, ',', '.') }}</td>
                            <td>{{ $item->article?->brand }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">La lista aún no tiene precios</td></tr>
                    @endforelse
                </x-data-table>
            @endif
        </div>
    </div>

    <livewire:administrative::price-lists.price-list-item-form-modal />
</div>

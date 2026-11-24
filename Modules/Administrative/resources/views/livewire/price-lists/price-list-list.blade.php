<div>
    <div class="card h-100">
        <div class="card-header">
            <h5 class="card-title mb-0">Listas</h5>
            <p class="text-muted small mb-0">Elige una para ver sus precios. Solo una lista activa por proveedor en cada fecha.</p>
        </div>
        <div class="card-body">
            <x-data-table :paginator="$this->lists" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="price-lists" :model-class="\Modules\Administrative\App\Models\PriceList::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-price-list-create" edit-event="open-price-list-edit" edit-param="priceListId" duplicable />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->lists->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->lists->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->lists->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->lists as $list)
                    <tr wire:key="price-list-{{ $list->id }}" role="button" wire:click="selectPriceList({{ $list->id }})"
                        class="{{ $this->rowStatusClass($list) }} {{ $activePriceListId === $list->id ? 'table-active' : '' }}">
                        <x-table.row-checkbox :id="$list->id" :selected="$selected" />
                        <td>
                            {{ $list->name }} @if ($list->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif
                            <div class="small text-body-secondary">{{ $list->getAttribute('items_count') }} precio(s)</div>
                        </td>
                        <td>{{ $list->provider?->name }}</td>
                        <td class="text-nowrap small">
                            {{ $list->valid_from->format('d/m/Y') }}
                            <div class="text-body-secondary">{{ $list->valid_to ? 'a '.$list->valid_to->format('d/m/Y') : 'sin fecha de fin' }}</div>
                        </td>
                        <td><span class="badge {{ $list->status->badgeClass() }}">{{ $list->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Sin listas</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:administrative::price-lists.price-list-form-modal />
</div>

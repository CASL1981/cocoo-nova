{{-- Detalle del contrato → Seguridad social y novedades (ContractNoveltyList). --}}
<div>
    @unless ($this->editable)
        <div class="alert alert-secondary py-2 small" role="alert" id="contract-novelties-locked">
            <i class="bi bi-lock me-1" aria-hidden="true"></i> El contrato está terminado: sus novedades solo se consultan.
        </div>
    @endunless

    <x-data-table :paginator="$this->novelties" :per-page-options="$this->perPageOptions()"
                  :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
        <x-slot:toolbar-right>
            <x-table.actions module="employee-contracts" :model-class="$this->rowModelClass()" :selected="$selected"
                             :single-active="$this->editable && $this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                             :create-event="$this->editable && $this->canViewSalary ? 'open-contract-novelty-create' : null"
                             edit-event="open-contract-novelty-edit" edit-param="noveltyId"
                             :toggle="false" :deletable="$this->editable" :restorable="$this->editable" />
        </x-slot:toolbar-right>

        <x-slot:before-table>
            <x-table.selection-banner :page-ids="$this->novelties->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                      :matching-count="$this->matchingSelectionCount($this->novelties->pluck('id')->all())" />
        </x-slot:before-table>

        <x-slot:head>
            <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                          :page-ids="$this->novelties->pluck('id')->all()" :selected="$selected" />
        </x-slot:head>

        @forelse ($this->novelties as $novelty)
            <tr wire:key="contract-novelty-{{ $novelty->id }}" class="{{ $this->rowStatusClass($novelty) }}">
                <x-table.row-checkbox :id="$novelty->id" :selected="$selected" />
                @foreach ($this->cells($novelty) as $index => $cell)
                    <td>
                        {{ $cell ?? '-' }}
                        @if ($index === 0 && $novelty->trashed())
                            <span class="badge bg-danger ms-1">Elim</span>
                        @elseif ($index === 0 && $novelty->isCurrent())
                            <span class="badge bg-success ms-1">Vigente</span>
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($this->columns()) + 1 }}" class="text-center text-muted py-4">Sin novedades: agrega la seguridad social del ingreso.</td></tr>
        @endforelse
    </x-data-table>

    <livewire:humanresources::contracts.contract-novelty-form-modal :contract-id="$contractId" :key="'contract-novelty-modal-'.$contractId" />
</div>

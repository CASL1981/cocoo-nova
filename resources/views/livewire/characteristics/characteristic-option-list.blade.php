<div>
    <div class="card h-100">
        <div class="card-header">
            <h5 class="card-title mb-0">Opciones{{ $this->characteristic ? ': '.$this->characteristic->name : '' }}</h5>
        </div>
        <div class="card-body">
            @if ($characteristicId === null)
                <p class="text-muted text-center py-5 mb-0">Selecciona una característica en el panel Características para ver sus opciones.</p>
            @else
                @if ($this->parentTrashed)
                    <div class="alert alert-warning py-2 small" role="alert">
                        La característica está eliminada: restáurala para gestionar sus opciones.
                    </div>
                @endif

                <x-data-table :paginator="$this->options" :per-page-options="$this->perPageOptions()"
                              :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                    <x-slot:toolbar-right>
                        <x-table.actions module="characteristics" :model-class="\App\Models\CharacteristicOption::class" :selected="$selected"
                                         :single-active="! $this->parentTrashed && $this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                         create-event="open-characteristic-option-create" edit-event="open-characteristic-option-edit" edit-param="optionId" duplicable />
                    </x-slot:toolbar-right>

                    <x-slot:before-table>
                        <x-table.selection-banner :page-ids="$this->options->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                                  :matching-count="$this->matchingSelectionCount($this->options->pluck('id')->all())" />
                    </x-slot:before-table>

                    <x-slot:head>
                        <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                      :page-ids="$this->options->pluck('id')->all()" :selected="$selected" />
                    </x-slot:head>

                    <x-slot:filters>
                        <x-table.filters :columns="$this->columns()" />
                    </x-slot:filters>

                    @forelse ($this->options as $option)
                        <tr wire:key="opt-{{ $option->id }}" class="{{ $this->rowStatusClass($option) }}">
                            <x-table.row-checkbox :id="$option->id" :selected="$selected" />
                            <td>{{ $option->name }} @if ($option->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                            <td><span class="badge {{ $option->status->badgeClass() }}">{{ $option->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">{{ $filterName === '' ? 'Sin opciones todavía' : 'Sin resultados para la búsqueda' }}</td></tr>
                    @endforelse
                </x-data-table>
            @endif
        </div>
    </div>

    <livewire:characteristics.characteristic-option-form-modal />
</div>

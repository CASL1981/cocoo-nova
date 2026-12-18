{{-- Pestaña de la hoja de vida: listado estándar de las líneas de un empleado (EmployeeResumeList). --}}
<div>
    @unless ($this->editable)
        <div class="alert alert-secondary py-2 small" role="alert" id="resume-inactive-notice">
            <i class="bi bi-lock me-1" aria-hidden="true"></i> El empleado no está activo: su hoja de vida solo se puede consultar.
        </div>
    @endunless

    <x-data-table :paginator="$this->lines" :per-page-options="$this->perPageOptions()"
                  :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
        <x-slot:toolbar-right>
            <x-table.actions :module="$this->module()" :model-class="$this->rowModelClass()" :selected="$selected"
                             :single-active="$this->editable && $this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                             :create-event="$this->editable ? $this->createEvent() : null" :edit-event="$this->editEvent()" edit-param="lineId"
                             :toggle="false" :deletable="$this->editable" :restorable="$this->editable" />
        </x-slot:toolbar-right>

        <x-slot:before-table>
            <x-table.selection-banner :page-ids="$this->lines->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                      :matching-count="$this->matchingSelectionCount($this->lines->pluck('id')->all())" />
        </x-slot:before-table>

        <x-slot:head>
            <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                          :page-ids="$this->lines->pluck('id')->all()" :selected="$selected" />
        </x-slot:head>

        <x-slot:filters>
            <x-table.filters :columns="$this->columns()" />
        </x-slot:filters>

        @forelse ($this->lines as $line)
            <tr wire:key="resume-line-{{ $line->id }}" class="{{ $this->rowStatusClass($line) }}">
                <x-table.row-checkbox :id="$line->id" :selected="$selected" />
                @foreach ($this->cells($line) as $index => $cell)
                    <td>
                        {{ $cell ?? '-' }}
                        @if ($index === 0 && $line->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($this->columns()) + 1 }}" class="text-center text-muted py-4">Sin registros</td></tr>
        @endforelse
    </x-data-table>

    <livewire:dynamic-component :is="$this->modalComponent()" :employee-id="$employeeId" :key="$this->modalComponent().'-'.$employeeId" />
</div>

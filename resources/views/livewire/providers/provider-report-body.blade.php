{{--
    Cuerpo común del reporte "Proveedores: información completa" (App\Livewire\Providers\ProviderReport, 2026-12-14).
    Las celdas salen de columns(): el nombre enlaza al detalle y las cifras van en pesos.
--}}
@php
    $scope = $this->providerScope();
    $paginator = $this->paginator;
    $columns = $this->columns();
@endphp

<div>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Proveedores {{ $scope->pluralLabel() }}: información completa</h4>
            <p class="text-muted small mb-0">
                Datos del FO-300-01 vigente de cada proveedor o, si no tiene, del último aprobado. Filtra en los encabezados,
                oculta columnas desde el pie de la tabla y exporta lo filtrado a Excel.
            </p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$paginator" :per-page-options="$this->perPageOptions()" :columns="$columns"
                          :hidden-columns="$this->activeHiddenColumns()" :leading-columns="0">
                <x-slot:toolbar-left>
                    <span class="small text-body-secondary" id="provider-report-total">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        {{ number_format($paginator->total()) }} de {{ number_format(count($this->reportRows)) }} proveedor(es)
                        @unless ($this->withSensitive)
                            · Las cifras financieras y los datos PEP solo los ven quienes verifican y el oficial de cumplimiento.
                        @endunless
                    </span>
                </x-slot:toolbar-left>
                <x-slot:toolbar-right>
                    <div class="table-actions-group">
                        <x-tooltip text="Limpiar filtros">
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-table-icon" wire:click="resetFilters" id="provider-report-reset" aria-label="Limpiar filtros">
                                <i class="bi bi-eraser"></i>
                            </button>
                        </x-tooltip>
                        <x-tooltip text="Exportar a Excel (con los filtros aplicados)">
                            <button type="button" class="btn btn-sm btn-outline-success btn-table-icon" wire:click="export" id="provider-report-export" aria-label="Exportar a Excel">
                                <i class="bi bi-file-earmark-excel"></i>
                            </button>
                        </x-tooltip>
                    </div>
                </x-slot:toolbar-right>

                <x-slot:head>
                    <x-table.head :columns="$columns" :sort-by="$sortBy" :sort-direction="$sortDirection" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$columns" :with-selection="false" />
                </x-slot:filters>

                @forelse ($paginator->items() as $row)
                    <tr wire:key="provider-report-{{ $row['key'] }}">
                        @foreach ($columns as $key => $meta)
                            @if ($key === 'name')
                                <td><a href="{{ route($this->showRoute(), $row['linkage_id']) }}" wire:navigate class="fw-semibold">{{ $row['name'] }}</a></td>
                            @elseif ($meta['money'] ?? false)
                                <td class="text-end text-nowrap">{{ $row[$key] !== null ? '$ '.number_format((float) $row[$key], 0, ',', '.') : '' }}</td>
                            @elseif (in_array($key, ['documents_expired', 'pep'], true) && $row[$key] === 'Sí')
                                <td><span class="badge {{ $key === 'pep' ? 'bg-dark' : 'bg-danger' }}">Sí</span></td>
                            @else
                                <td>{{ $row[$key] ?? '' }}</td>
                            @endif
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="text-center text-muted py-4">
                        {{ $this->reportRows === [] ? 'No hay proveedores en este proceso.' : 'Ningún proveedor coincide con los filtros.' }}
                    </td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>
</div>

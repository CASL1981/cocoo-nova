{{--
    Matriz de permisos del rol: módulos agrupados por área (PermissionCatalog::GROUPS) × acciones.

    El buscador, la casilla "Todos" de cada fila y los contadores viven en Alpine (permissionMatrix,
    resources/js/app.js) y trabajan sobre $wire.matrix sin peticiones: ocultar una fila no
    desmarca nada y Guardar envía la matriz completa, validada contra el catálogo en el servidor.
--}}
<div>
    <x-modal wire-model="show" :title="$role ? ($readOnly ? 'Permisos de '.$role->name.'
    (solo lectura)' : 'Permisos de '.$role->name) : 'Permisos'" size="xl">
        <div class="modal-body">
            @if ($role)
                <div x-data="permissionMatrix({ modules: @js($modules), actions: @js(array_keys($actions)) })">
                    <div class="permission-toolbar">
                        <div class="permission-search">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input type="search" class="form-control form-control-sm" x-model="search"
                                   placeholder="Buscar módulo…" aria-label="Buscar módulo" autocomplete="off">
                        </div>
                        <span class="permission-total">
                            <strong x-text="total()"></strong> de {{ count($modules) * count($actions) }} permisos marcados
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle permission-table mb-0">
                            <thead>
                                <tr>
                                    <th class="permission-module-header">Módulo / Recurso</th>
                                    <th class="text-center permission-action-header permission-all-header">
                                        <i class="bi bi-check2-all" aria-hidden="true"></i>
                                        <span>Todos</span>
                                    </th>
                                    @foreach ($actions as $action => $label)
                                        <th class="text-center permission-action-header">
                                            <i class="bi {{ $actionIcons[$action] ?? 'bi-circle' }}" aria-hidden="true"></i>
                                            <span>{{ $label }}</span>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($groups as $group => $groupModules)
                                    <tr class="permission-group-row" x-show="groupVisible(@js(array_keys($groupModules)))">
                                        <th colspan="{{ count($actions) + 2 }}">{{ $group }}</th>
                                    </tr>
                                    @foreach ($groupModules as $module => $label)
                                        <tr data-module="{{ $module }}" x-show="matches('{{ $module }}')">
                                            <td class="fw-semibold permission-module">
                                                <i class="bi {{ $moduleIcons[$module] ?? 'bi-grid-3x3-gap-fill' }}" aria-hidden="true"></i>
                                                <span>{{ $label }}</span>
                                                <span class="permission-row-count" x-text="`${rowCount('{{ $module }}')}/${actions.length}`"></span>
                                            </td>
                                            <td class="text-center permission-all-cell">
                                                <input type="checkbox" class="form-check-input permission-checkbox"
                                                       :checked="rowCount('{{ $module }}') === actions.length"
                                                       x-effect="$el.indeterminate = rowCount('{{ $module }}') > 0 && rowCount('{{ $module }}') < actions.length"
                                                       x-on:change="toggleRow('{{ $module }}', $event.target.checked)"
                                                       aria-label="Todos los permisos de {{ $label }}" @disabled($readOnly)>
                                            </td>
                                            @foreach ($actions as $action => $actionLabel)
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input permission-checkbox"
                                                           wire:model="matrix.{{ $module }}.{{ $action }}"
                                                           aria-label="{{ $actionLabel }} en {{ $label }}" @disabled($readOnly)>
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                @endforeach
                                <tr x-show="noResults()" x-cloak>
                                    <td colspan="{{ count($actions) + 2 }}" class="text-center text-muted py-4">
                                        Ningún módulo coincide con «<span x-text="search"></span>».
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <x-slot:footer>
            @if ($readOnly)
                <button type="button" class="btn btn-light" x-on:click="open = false">Cerrar</button>
            @else
                <button type="button" class="btn btn-light" x-on:click="open = false">Cancelar</button>
                <button type="button" wire:click="save" class="btn btn-primary">
                    Guardar <span wire:loading class="spinner-border spinner-border-sm ms-1"></span>
                </button>
            @endif
        </x-slot:footer>
    </x-modal>
</div>
